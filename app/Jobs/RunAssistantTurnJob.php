<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Ai\Agents\StockflowAssistant;
use App\Ai\AssistantConversationContext;
use App\Ai\AssistantConversationLock;
use App\Ai\AssistantConversationTitleService;
use App\Ai\AssistantDecisionGuard;
use App\Ai\AssistantTurnEventRecorder;
use App\Ai\AssistantTurnService;
use App\Ai\ConversationRepository;
use App\Enums\AssistantTurnStatusEnum;
use App\Exceptions\AssistantTurnCancelledException;
use App\Models\AssistantTurn;
use App\Models\User;
use App\Support\ActiveStoreResolver;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Context;
use InvalidArgumentException;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Streaming\Events\StreamEnd;
use Laravel\Ai\Streaming\Events\StreamEvent;
use Laravel\Ai\Streaming\Events\TextDelta;
use Laravel\Ai\Streaming\Events\ToolApprovalRequest;
use Thinkycz\LaravelCore\Support\Typer;
use Throwable;

final class RunAssistantTurnJob implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    /**
     * Worker timeout exceeds the provider generation limit.
     */
    public const int TIMEOUT = 150;

    /**
     * Provider work is attempted once; idempotent manual retry is explicit.
     */
    public int $tries = 1;

    /**
     * Maximum seconds allowed by the queue worker.
     */
    public int $timeout = self::TIMEOUT;

    /**
     * Create one durable turn runner.
     */
    public function __construct(
        /**
         * Stable durable turn identifier.
         */
        public readonly string $turnId,
        /**
         * Bounded conversation-lock admission attempt.
         */
        public readonly int $lockAttempt = 0,
        /**
         * Active-store snapshot from the browser session that submitted the turn.
         */
        public readonly int|null $activeStoreId = null,
        /**
         * Encrypted queue context used only to update the originating browser session.
         */
        public readonly string|null $browserSessionId = null,
    )
    {
        $this->onConnection('assistant');
        $this->onQueue('assistant');
    }

    /**
     * Execute and journal the native Laravel AI stream independently of HTTP.
     */
    public function handle(
        AssistantTurnService $turns,
        AssistantTurnEventRecorder $events,
        ConversationRepository $conversations,
        AssistantDecisionGuard $decisions,
        AssistantConversationLock $locks,
        AssistantConversationContext $context,
        AssistantConversationTitleService $titles,
    ): void {
        $turn = AssistantTurn::query()->whereKey($this->turnId)->first();

        if (!$turn instanceof AssistantTurn || $turn->getStatus()->terminal()) {
            return;
        }

        $actor = User::query()->whereKey($turn->getActorUserId())->first();

        if (!$actor instanceof User) {
            $turns->transition($turn, AssistantTurnStatusEnum::FAILED, 'The assistant actor no longer exists.');

            return;
        }

        $conversation = $conversations->findOwned($turn->getConversationId(), $actor);

        if (!$conversation instanceof Conversation) {
            $turns->transition($turn, AssistantTurnStatusEnum::FAILED, 'The assistant conversation no longer exists.');

            return;
        }

        $lock = $locks->tryAcquire($turn->getConversationId());

        if ($lock === null) {
            if ($this->lockAttempt < 3) {
                \dispatch(new self(
                    $this->turnId,
                    $this->lockAttempt + 1,
                    $this->activeStoreId,
                    $this->browserSessionId,
                ))->delay(\now()->addSecond());
            } else {
                $turns->transition($turn, AssistantTurnStatusEnum::FAILED, 'The conversation remained busy.');
            }

            return;
        }

        $nativeStreamCompleted = false;
        $completionStatus = AssistantTurnStatusEnum::COMPLETED;

        try {
            $turns->transition($turn, AssistantTurnStatusEnum::RUNNING);
            Context::add('assistant_turn_id', $turn->getTurnId());
            Context::add(ActiveStoreResolver::SESSION_ID_CONTEXT, $this->browserSessionId);
            $input = $turn->getInputPayload();
            $prompt = match ($turn->getKind()) {
                'message', 'recovery' => Typer::assertString($input['message'] ?? null),
                'decisions' => $decisions->decisions($conversation, Typer::assertStringKeyArray(Typer::assertArray($input['decisions'] ?? null))),
                default => throw new InvalidArgumentException('Unknown assistant turn kind.'),
            };
            $pendingMessageId = $conversations->latestPendingMessageId($conversation);
            $context->recentMessages($turn->getConversationId());
            $response = StockflowAssistant::make(
                actor: $actor,
                assistantConversationId: $turn->getConversationId(),
                activeStoreId: $this->activeStoreId,
            )
                ->continue($turn->getConversationId(), $actor)
                ->stream($prompt);
            $awaitingApproval = false;
            $lastStreamEnd = null;
            $textDeltas = [];

            foreach ($response as $event) {
                if (!$event instanceof StreamEvent) {
                    continue;
                }

                $turn->refresh();

                if ($turn->getStatus() === AssistantTurnStatusEnum::CANCEL_REQUESTED) {
                    $events->flush($turn);
                    $turns->transition($turn, AssistantTurnStatusEnum::CANCELLED);

                    return;
                }

                if ($event instanceof StreamEnd) {
                    $lastStreamEnd = $event;

                    continue;
                }

                if ($event instanceof TextDelta) {
                    $textDeltas[] = $event;
                }

                $events->record($turn, $event, $pendingMessageId);
                $awaitingApproval = $awaitingApproval || $event instanceof ToolApprovalRequest;
            }

            $nativeStreamCompleted = true;
            $completionStatus = $awaitingApproval
                ? AssistantTurnStatusEnum::AWAITING_APPROVAL
                : AssistantTurnStatusEnum::COMPLETED;

            if ($lastStreamEnd instanceof StreamEnd) {
                if (\in_array($turn->getKind(), ['message', 'recovery'], true)) {
                    $titles->generate(
                        $conversation,
                        $actor,
                        Typer::assertString($input['message'] ?? null),
                        TextDelta::combine($textDeltas),
                    );
                }

                $events->record($turn, $lastStreamEnd, $pendingMessageId);
            }

            $turns->transition($turn, $completionStatus);
            $context->recentMessages($turn->getConversationId());
            $context->refreshSummary($conversation);
        } catch (AssistantTurnCancelledException) {
            $turns->transition($turn, AssistantTurnStatusEnum::CANCELLED);
        } catch (Throwable $exception) {
            if ($nativeStreamCompleted) {
                $turns->transition($turn, $completionStatus);
                \report($exception);

                return;
            }

            $events->error($turn, 'AI assistant generation failed.');
            $turns->transition($turn, AssistantTurnStatusEnum::FAILED, $exception->getMessage());
            \report($exception);
        } finally {
            Context::forget('assistant_turn_id');
            Context::forget(ActiveStoreResolver::SESSION_ID_CONTEXT);
            $lock->release();
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\BankStatements;

use App\Enums\BankStatementStatusEnum;
use App\Enums\BankStatementTransactionCategoryEnum;
use App\Enums\FilesystemDiskEnum;
use App\Enums\OperationalActivityTypeEnum;
use App\Jobs\ParseBankStatementJob;
use App\Models\BankStatement;
use App\Models\BankStatementTransaction;
use App\Models\Store;
use App\Models\User;
use App\Support\OperationalActivityService;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Thinkycz\LaravelCore\Support\Resolver;
use Thinkycz\LaravelCore\Support\Typer;
use Throwable;

final class BankStatementService
{
    /**
     * Store an original document and queue its first parsing attempt.
     *
     * @return array{statement: BankStatement, created: bool, queued: bool}
     */
    public function upload(User $actor, Store $store, UploadedFile $file): array
    {
        $this->assertAdministrator($actor, $store->getUserId());
        $owner = $actor->resolveScopeUser();
        if ($store->getUserId() !== $owner->getKey() || !$store->isActive() || $store->isWarehouse()) {
            \abort(404);
        }

        $sha256 = \hash_file('sha256', $file->getPathname());

        if ($sha256 === false) {
            throw new RuntimeException('Bank statement checksum could not be calculated.');
        }

        $existing = BankStatement::query()
            ->where('user_id', $owner->getKey())
            ->where('sha256', $sha256)
            ->first();

        if ($existing instanceof BankStatement) {
            return ['statement' => $existing, 'created' => false, 'queued' => false];
        }

        $path = 'bank-statements/' . $actor->getKey() . '/' . $store->getKey() . '/' . Str::random(40) . '.pdf.encrypted';
        $stored = Resolver::resolveFilesystemManager()
            ->disk(FilesystemDiskEnum::Private->value)
            ->put($path, Resolver::resolveEncrypter()->encryptString($file->getContent()));

        if (!$stored) {
            throw new RuntimeException('Bank statement could not be stored.');
        }

        try {
            $result = DB::transaction(function () use ($actor, $owner, $store, $file, $path, $sha256): array {
                $store = Typer::assertInstance(
                    Store::query()->whereKey($store->getKey())->lockForUpdate()->firstOrFail(),
                    Store::class,
                );
                if ($store->getUserId() !== $owner->getKey() || !$store->isActive() || $store->isWarehouse()) {
                    \abort(404);
                }

                $existing = BankStatement::query()
                    ->where('user_id', $owner->getKey())
                    ->where('sha256', $sha256)
                    ->first();
                if ($existing instanceof BankStatement) {
                    return ['statement' => $existing, 'created' => false];
                }

                return [
                    'statement' => BankStatement::query()->create([
                        'user_id' => $owner->getKey(),
                        'store_id' => $store->getKey(),
                        'uploaded_by_user_id' => $actor->getKey(),
                        'status' => BankStatementStatusEnum::QUEUED->value,
                        'original_path' => $path,
                        'original_name' => $file->getClientOriginalName(),
                        'original_mime' => 'application/pdf',
                        'original_size' => $file->getSize(),
                        'sha256' => $sha256,
                        'attempt_count' => 0,
                        'parse_generation' => 1,
                        'queued_at' => \now(),
                    ]),
                    'created' => true,
                ];
            });
        } catch (QueryException $exception) {
            if (!$this->isUniqueConstraintViolation($exception)) {
                Resolver::resolveFilesystemManager()->disk(FilesystemDiskEnum::Private->value)->delete($path);
                throw $exception;
            }

            Resolver::resolveFilesystemManager()->disk(FilesystemDiskEnum::Private->value)->delete($path);
            $existing = BankStatement::query()
                ->where('user_id', $owner->getKey())
                ->where('sha256', $sha256)
                ->first();
            if (!$existing instanceof BankStatement) {
                throw $exception;
            }

            return ['statement' => $existing, 'created' => false, 'queued' => false];
        } catch (Throwable $throwable) {
            Resolver::resolveFilesystemManager()->disk(FilesystemDiskEnum::Private->value)->delete($path);
            throw $throwable;
        }

        $statement = $result['statement'];
        if (!$result['created']) {
            Resolver::resolveFilesystemManager()->disk(FilesystemDiskEnum::Private->value)->delete($path);

            return ['statement' => $statement, 'created' => false, 'queued' => false];
        }

        $queued = $this->dispatchParsing($statement);

        return ['statement' => $statement, 'created' => true, 'queued' => $queued];
    }

    /**
     * Delete the owned import, staging durable private-file cleanup before commit.
     */
    public function delete(BankStatement $statement, User $actor, string|null $revision = null): void
    {
        $this->assertAdministrator($actor, $statement->getUserId());
        DB::transaction(function () use ($statement, $actor, $revision): void {
            Store::query()->whereKey($statement->getStoreId())->lockForUpdate()->firstOrFail();
            $statement = $this->lockedStatement($statement, $revision);
            $path = $statement->getOriginalPath();
            $marker = 'bank-statement-deletions/' . \hash('sha256', $path);
            $disk = Resolver::resolveFilesystemManager()->disk(FilesystemDiskEnum::Private->value);
            if (!$disk->put($marker, Resolver::resolveEncrypter()->encryptString($path))) {
                throw new RuntimeException('statement_delete_failed');
            }
            $this->notifyChange(OperationalActivityTypeEnum::BANK_STATEMENT_DELETED, $statement, $actor);
            $statement->delete();
            DB::afterCommit(fn() => $this->cleanupOriginal($marker));
        });
    }

    /**
     * Retry private file cleanup after crashes, storage failures or queue outages.
     */
    public function cleanupDeletedOriginals(): void
    {
        foreach (Resolver::resolveFilesystemManager()->disk(FilesystemDiskEnum::Private->value)->files('bank-statement-deletions') as $marker) {
            $this->cleanupOriginal($marker);
        }
    }

    /**
     * Decrypt an archived original into memory for an authorized consumer.
     */
    public function originalContents(BankStatement $statement): string
    {
        $encrypted = Resolver::resolveFilesystemManager()
            ->disk(FilesystemDiskEnum::Private->value)
            ->get($statement->getOriginalPath());

        return Resolver::resolveEncrypter()->decryptString(Typer::assertString($encrypted));
    }

    /**
     * Find one statement within the authenticated company scope.
     */
    public function findOwned(User $actor, int $id): BankStatement
    {
        $query = BankStatement::query();
        BankStatement::scopeForUser($query, $actor->resolveScopeUser());

        return Typer::assertInstance($query->whereKey($id)->firstOrFail(), BankStatement::class);
    }

    /**
     * Replace the current unconfirmed draft with validated parser output.
     *
     * @param array<string, mixed> $payload
     */
    public function applyParsed(BankStatement $statement, array $payload, int $generation): void
    {
        $integrity = new BankStatementIntegrityService();
        $sourcePayload = $payload;
        $payload = $integrity->normalizeParsedPayload($payload);

        DB::transaction(function () use ($statement, $payload, $sourcePayload, $integrity, $generation): void {
            $this->lockActiveStore($statement->getStoreId());
            $statement = BankStatement::query()->whereKey($statement->getKey())->lockForUpdate()->first();
            if (!$statement instanceof BankStatement) {
                return;
            }
            if ($generation !== $statement->getParseGeneration() ||
                !\in_array($statement->getStatus(), [BankStatementStatusEnum::QUEUED, BankStatementStatusEnum::PROCESSING], true)) {
                return;
            }

            $warnings = $integrity->warnings($payload);

            if (Typer::assertString($payload['currency'] ?? null) !== 'CZK') {
                $warnings[] = 'unsupported_currency';
            }

            $logicalDuplicate = BankStatement::query()
                ->where('user_id', $statement->getUserId())
                ->where('store_id', $statement->getStoreId())
                ->whereDate('period_from', Typer::assertString($payload['period_from'] ?? null))
                ->whereDate('period_to', Typer::assertString($payload['period_to'] ?? null))
                ->whereKeyNot($statement->getKey())
                ->get()
                ->contains(static fn(BankStatement $candidate): bool => $candidate->matchesAccount(
                    Typer::assertNullableString($payload['iban'] ?? null),
                    Typer::assertNullableString($payload['account_number'] ?? null),
                    Typer::assertNullableString($payload['bank_code'] ?? null),
                ));

            if ($logicalDuplicate) {
                $statement->update([
                    'status' => $this->failureStatus($statement)->value,
                    'last_error' => 'duplicate_statement',
                    'parsed_at' => \now(),
                ]);

                return;
            }

            $statement->transactions()->delete();

            $position = 0;

            foreach (Typer::assertArray($payload['transactions'] ?? []) as $transaction) {
                $row = Typer::assertStringKeyArray(Typer::assertArray($transaction));
                ++$position;
                $statement->transactions()->create([
                    ...$this->transactionAttributes($row),
                    'position' => $position,
                    'source_payload' => $row,
                    'manually_edited' => false,
                ]);
            }

            $statement->update([
                'status' => BankStatementStatusEnum::REVIEW->value,
                'bank_code' => Typer::assertNullableString($payload['bank_code'] ?? null),
                'bank_name' => Typer::assertString($payload['bank_name'] ?? null),
                'account_name' => Typer::parseNullableString($payload['account_name'] ?? null),
                'account_number' => Typer::parseNullableString($payload['account_number'] ?? null),
                'iban' => Typer::parseNullableString($payload['iban'] ?? null),
                'bic' => Typer::parseNullableString($payload['bic'] ?? null),
                'currency' => Typer::assertString($payload['currency'] ?? null),
                'statement_number' => Typer::assertNullableString($payload['statement_number'] ?? null),
                'period_from' => Typer::assertString($payload['period_from'] ?? null),
                'period_to' => Typer::assertString($payload['period_to'] ?? null),
                'opening_balance' => \mb_trim(Typer::assertString($payload['opening_balance'] ?? null)),
                'total_credits' => $this->nullableTrimmedString($payload['total_credits'] ?? null),
                'total_debits' => $this->nullableTrimmedString($payload['total_debits'] ?? null),
                'closing_balance' => \mb_trim(Typer::assertString($payload['closing_balance'] ?? null)),
                'available_balance' => $this->nullableTrimmedString($payload['available_balance'] ?? null),
                'credit_count' => Typer::assertNullableInt($payload['credit_count'] ?? null),
                'debit_count' => Typer::assertNullableInt($payload['debit_count'] ?? null),
                'parse_warnings' => \array_values(\array_unique($warnings)),
                'raw_ai_response' => $sourcePayload,
                'last_error' => null,
                'parsed_at' => \now(),
            ]);
        });
    }

    /**
     * Replace editable transaction rows with the administrator-reviewed draft.
     *
     * @param list<array<string, mixed>> $rows
     */
    public function updateDraft(BankStatement $statement, array $rows, User $actor, string|null $revision = null): void
    {
        DB::transaction(function () use ($statement, $rows, $actor, $revision): void {
            $this->lockActiveStore($statement->getStoreId());
            $statement = $this->lockedStatement($statement, $revision);
            $this->assertAdministrator($actor, $statement->getUserId());
            if ($statement->getStatus() !== BankStatementStatusEnum::REVIEW) {
                throw new InvalidArgumentException('statement_not_editable');
            }

            $existingById = [];

            foreach ($statement->getTransactions() as $existing) {
                $existingById[$existing->getKey()] = $existing;
            }

            $statement->transactions()->delete();

            foreach ($rows as $position => $row) {
                $existingId = Typer::parseNullableInt($row['id'] ?? null);
                $existing = $existingId === null ? null : ($existingById[$existingId] ?? null);
                $statement->transactions()->create([
                    ...$this->transactionAttributes($row, $existing),
                    'position' => $position + 1,
                    'source_payload' => null,
                    'manually_edited' => true,
                ]);
            }

            $warnings = (new BankStatementIntegrityService())->warnings([
                'opening_balance' => $statement->getOpeningBalance(),
                'total_credits' => $statement->getTotalCredits(),
                'total_debits' => $statement->getTotalDebits(),
                'closing_balance' => $statement->getClosingBalance(),
                'credit_count' => $statement->getCreditCount(),
                'debit_count' => $statement->getDebitCount(),
                'transactions' => $rows,
            ]);

            if ($statement->getCurrency() !== 'CZK') {
                $warnings[] = 'unsupported_currency';
            }

            $statement->update(['review_revision' => $statement->getReviewVersion() + 1, 'parse_warnings' => $warnings]);
        });
    }

    /**
     * Confirm a structurally valid reviewed statement.
     */
    public function confirm(BankStatement $statement, User $actor, string|null $revision = null): void
    {
        DB::transaction(function () use ($statement, $actor, $revision): void {
            $this->lockActiveStore($statement->getStoreId());
            $statement = $this->lockedStatement($statement, $revision);
            $this->assertAdministrator($actor, $statement->getUserId());
            if ($statement->getStatus() !== BankStatementStatusEnum::REVIEW) {
                throw new InvalidArgumentException('statement_not_confirmable');
            }

            if ($statement->getParseWarnings() !== []) {
                throw new InvalidArgumentException('statement_integrity_failed');
            }

            foreach ($statement->getTransactions() as $transaction) {
                if ($transaction->getCategory()->reconciliable() &&
                    ($transaction->getSalesFrom() === null || $transaction->getSalesTo() === null)
                ) {
                    throw new InvalidArgumentException('statement_period_missing');
                }
            }

            $statement->update([
                'status' => BankStatementStatusEnum::CONFIRMED->value,
                'review_revision' => $statement->getReviewVersion() + 1,
                'confirmed_by_user_id' => $actor->getKey(),
                'confirmed_at' => \now(),
            ]);
            $this->notifyChange(OperationalActivityTypeEnum::BANK_STATEMENT_CONFIRMED, $statement, $actor);
        });
    }

    /**
     * Return a confirmed statement to editable review.
     */
    public function reopen(BankStatement $statement, User $actor, string|null $revision = null): void
    {
        DB::transaction(function () use ($statement, $actor, $revision): void {
            $this->lockActiveStore($statement->getStoreId());
            $statement = $this->lockedStatement($statement, $revision);
            $this->assertAdministrator($actor, $statement->getUserId());
            if ($statement->getStatus() !== BankStatementStatusEnum::CONFIRMED) {
                throw new InvalidArgumentException('statement_not_reopenable');
            }

            $statement->update([
                'status' => BankStatementStatusEnum::REVIEW->value,
                'review_revision' => $statement->getReviewVersion() + 1,
                'reopened_by_user_id' => $actor->getKey(),
                'reopened_at' => \now(),
                'confirmed_by_user_id' => null,
                'confirmed_at' => null,
            ]);
            $this->notifyChange(OperationalActivityTypeEnum::BANK_STATEMENT_REOPENED, $statement, $actor);
        });
    }

    /**
     * Queue a new parsing attempt without discarding the current draft first.
     */
    public function retry(BankStatement $statement, User $actor, string|null $revision = null): bool
    {
        $statement = DB::transaction(function () use ($statement, $actor, $revision): BankStatement {
            $this->lockActiveStore($statement->getStoreId());
            $requestedStatus = $statement->getStatus();
            $requestedGeneration = $statement->getParseGeneration();
            $statement = $this->lockedStatement($statement, $revision);
            $this->assertAdministrator($actor, $statement->getUserId());
            // Reanalysis of a confirmed statement must be requested after confirmation.
            if (($statement->getStatus() === BankStatementStatusEnum::CONFIRMED && $requestedStatus !== BankStatementStatusEnum::CONFIRMED) ||
                $requestedGeneration !== $statement->getParseGeneration() ||
                !\in_array($statement->getStatus(), [BankStatementStatusEnum::REVIEW, BankStatementStatusEnum::FAILED, BankStatementStatusEnum::CONFIRMED], true)
            ) {
                throw new InvalidArgumentException('statement_not_retryable');
            }

            $statement->update([
                'status' => BankStatementStatusEnum::QUEUED->value,
                'parse_generation' => $statement->getParseGeneration() + 1,
                'confirmed_at' => null,
                'confirmed_by_user_id' => null,
                'last_error' => null,
                'queued_at' => \now(),
                'started_at' => null,
                'parsed_at' => null,
            ]);

            return $statement;
        });

        return $this->dispatchParsing($statement);
    }

    /**
     * Fence and requeue active imports during deployment with workers stopped.
     *
     * @return array{queued: int, failed: int}
     */
    public function requeueActiveImports(): array
    {
        $result = ['queued' => 0, 'failed' => 0];
        foreach (BankStatement::query()->whereIn('status', [BankStatementStatusEnum::QUEUED->value, BankStatementStatusEnum::PROCESSING->value])->lazyById(100) as $candidate) {
            $statement = DB::transaction(function () use ($candidate): BankStatement|null {
                $statement = $this->lockedStatement($candidate);
                if (!\in_array($statement->getStatus(), [BankStatementStatusEnum::QUEUED, BankStatementStatusEnum::PROCESSING], true) ||
                    $statement->getParseGeneration() !== $candidate->getParseGeneration()) {
                    return null;
                }
                $statement->update([
                    'status' => BankStatementStatusEnum::QUEUED->value,
                    'parse_generation' => $statement->getParseGeneration() + 1,
                    'queued_at' => \now(),
                    'started_at' => null,
                    'parsed_at' => null,
                    'last_error' => null,
                ]);

                return $statement;
            });
            if ($statement instanceof BankStatement) {
                ++$result[$this->dispatchParsing($statement) ? 'queued' : 'failed'];
            }
        }

        return $result;
    }

    /**
     * Mark a parsing attempt as failed with a non-sensitive error key.
     */
    public function fail(BankStatement $statement, string $error, int $generation, string|null $staleBefore = null): void
    {
        DB::transaction(function () use ($statement, $error, $generation, $staleBefore): void {
            $statement = BankStatement::query()->whereKey($statement->getKey())->lockForUpdate()->first();
            if (!$statement instanceof BankStatement) {
                return;
            }
            if ($generation !== $statement->getParseGeneration() ||
                !\in_array($statement->getStatus(), [BankStatementStatusEnum::QUEUED, BankStatementStatusEnum::PROCESSING], true)) {
                return;
            }

            if ($staleBefore !== null && !BankStatement::query()->whereKey($statement->getKey())
                ->where('status', BankStatementStatusEnum::PROCESSING->value)
                ->where('started_at', '<=', $staleBefore)->exists()) {
                return;
            }

            $statement->update([
                'status' => $this->failureStatus($statement)->value,
                'last_error' => $error,
                'parsed_at' => \now(),
            ]);
        });
    }

    /**
     * Journal import lifecycle without document or bank-account data.
     */
    private function notifyChange(OperationalActivityTypeEnum $type, BankStatement $statement, User $actor): void
    {
        OperationalActivityService::dispatchForStore(
            $type,
            $actor,
            $statement->getStore(),
            $type === OperationalActivityTypeEnum::BANK_STATEMENT_DELETED ? 'bank-statements.index' : 'bank-statements.show',
            $type === OperationalActivityTypeEnum::BANK_STATEMENT_DELETED ? [] : ['bankStatement' => $statement->getKey()],
            [
                'Slack bank statement' => '#' . $statement->getKey(),
                'Slack statement period' => ($statement->getPeriodFrom()?->toDateString() ?? '—') . ' – ' . ($statement->getPeriodTo()?->toDateString() ?? '—'),
            ],
        );
    }

    /**
     * A row lock distinguishes a committed deletion from an in-flight or rolled-back one.
     */
    private function cleanupOriginal(string $marker): void
    {
        try {
            $disk = Resolver::resolveFilesystemManager()->disk(FilesystemDiskEnum::Private->value);
            if (!$disk->exists($marker)) {
                return;
            }
            $path = Resolver::resolveEncrypter()->decryptString(Typer::assertString($disk->get($marker)));
            DB::transaction(static function () use ($disk, $path, $marker): void {
                $existing = BankStatement::query()->where('original_path', $path)->lockForUpdate()->first();
                if ($existing instanceof BankStatement || !$disk->exists($path) || $disk->delete($path)) {
                    $disk->delete($marker);
                }
            });
        } catch (Throwable) {
            // The durable marker remains for the scheduled maintenance retry.
        }
    }

    /**
     * Keep previous parsed metadata and transactions editable after a failed reanalysis.
     */
    private function failureStatus(BankStatement $statement): BankStatementStatusEnum
    {
        return ($statement->hasParserResponse() || $statement->transactions()->exists()) && $statement->getPeriodFrom() !== null && $statement->getPeriodTo() !== null &&
            $statement->getOpeningBalance() !== null && $statement->getClosingBalance() !== null
            ? BankStatementStatusEnum::REVIEW : BankStatementStatusEnum::FAILED;
    }

    /**
     * Require the owning administrator for user-initiated bank mutations.
     */
    private function assertAdministrator(User $actor, int $ownerId): void
    {
        if (!$actor->isAdmin() || $ownerId !== $actor->getKey()) {
            \abort(404);
        }
    }

    /**
     * Normalize transaction attributes shared by parser and manual review.
     *
     * @param array<string, mixed> $row
     *
     * @return array<string, bool|string|null>
     */
    private function transactionAttributes(
        array $row,
        BankStatementTransaction|null $existing = null,
    ): array
    {
        $category = BankStatementTransactionCategoryEnum::from(Typer::assertString($row['category'] ?? null));

        return [
            'booked_on' => Typer::assertString($row['booked_on'] ?? null),
            'executed_on' => Typer::parseNullableString($row['executed_on'] ?? null),
            'item_type' => Typer::assertString($row['item_type'] ?? null),
            'amount' => \mb_trim(Typer::assertString($row['amount'] ?? null)),
            'currency' => Typer::assertString($row['currency'] ?? null),
            'counterparty_name' => Typer::parseNullableString($row['counterparty_name'] ?? null),
            'counterparty_account' => $existing instanceof BankStatementTransaction
                ? $existing->getCounterpartyAccount()
                : Typer::parseNullableString($row['counterparty_account'] ?? null),
            'variable_symbol' => Typer::parseNullableString($row['variable_symbol'] ?? null),
            'constant_symbol' => Typer::parseNullableString($row['constant_symbol'] ?? null),
            'specific_symbol' => Typer::parseNullableString($row['specific_symbol'] ?? null),
            'description' => Typer::parseNullableString($row['description'] ?? null),
            'category' => $category->value,
            'sales_from' => Typer::parseNullableString($row['sales_from'] ?? null),
            'sales_to' => Typer::parseNullableString($row['sales_to'] ?? null),
            'review_note' => Typer::parseNullableString($row['review_note'] ?? null),
        ];
    }

    /**
     * Resolve the current parent state under a row lock.
     */
    private function lockedStatement(BankStatement $statement, string|null $revision = null): BankStatement
    {
        $locked = Typer::assertInstance(
            BankStatement::query()->whereKey($statement->getKey())->lockForUpdate()->firstOrFail(),
            BankStatement::class,
        );
        if ($revision !== null && $revision !== $locked->getReviewRevision()) {
            throw new InvalidArgumentException('statement_review_changed');
        }

        return $locked;
    }

    /**
     * Block prospective import mutations after a store is deactivated.
     */
    private function lockActiveStore(int $storeId): Store
    {
        $store = Typer::assertInstance(
            Store::query()->whereKey($storeId)->lockForUpdate()->firstOrFail(),
            Store::class,
        );
        if (!$store->isActive() || $store->isWarehouse()) {
            \abort(404);
        }

        return $store;
    }

    /**
     * Match only database uniqueness failures, preserving unrelated integrity errors.
     */
    private function isUniqueConstraintViolation(QueryException $exception): bool
    {
        $driverCode = $exception->errorInfo[1] ?? null;

        return (string) $exception->getCode() === '23000' && \in_array($driverCode, [19, 1062], true);
    }

    /**
     * Queue parsing while preserving a recoverable failed row on transport errors.
     */
    private function dispatchParsing(BankStatement $statement): bool
    {
        try {
            \dispatch(new ParseBankStatementJob($statement->getKey(), $statement->getParseGeneration()));
        } catch (Throwable) {
            $this->fail($statement, 'queue_dispatch_failed', $statement->getParseGeneration());

            return false;
        }

        return true;
    }

    /**
     * Trim an optional parser string without changing null semantics.
     */
    private function nullableTrimmedString(mixed $value): string|null
    {
        $value = Typer::parseNullableString($value);

        return $value === null ? null : \mb_trim($value);
    }
}

<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import Button from '@/components/ui/Button.vue';
import Modal from '@/components/ui/Modal.vue';
import PayoutEstimate from '@/components/PayoutEstimate.vue';
import MarketplaceFeeBreakdown from '@/components/MarketplaceFeeBreakdown.vue';
import { Link } from '@inertiajs/vue3';
import { formatMoney } from '@/lib/format';
import {
    formatCzechDate,
    formatCzechDateRange,
} from '@/composables/useCzechDate';
import { useRoute } from '@/composables/useRoute';
import type {
    BankReviewProps,
    Transaction,
    useBankReview,
} from './useBankReview';
const route = useRoute();
const props = defineProps<{
    statement: BankReviewProps['statement'];
    transaction: Transaction;
    review: ReturnType<typeof useBankReview>;
}>();
const {
    automaticSource,
    requests,
    recommendPeriod,
    recommendationStale,
    candidatesFor,
    applyCandidate,
    isPending,
    resultFor,
    reasonFor,
} = props.review;
const emit = defineEmits<{ close: [] }>();

const { t } = useI18n();
</script>
<template>
    <Modal
        :open="true"
        :title="t('bank_statements.transaction.details')"
        size="lg"
        body-class="max-h-[75dvh] overflow-y-auto space-y-5"
        @close="emit('close')"
    >
        <div>
            <p class="font-semibold">
                {{ transaction.item_type }}
            </p>
            <p>
                {{ transaction.counterparty_name }}
            </p>
            <p>
                {{ formatCzechDate(transaction.booked_on) }}
                ·
                {{ formatMoney(transaction.amount) }}
            </p>
        </div>
        <div>
            <h3 class="font-semibold">
                {{ t('bank_statements.transaction.sales_period') }}
            </h3>
            <p>
                {{
                    transaction.sales_from && transaction.sales_to
                        ? formatCzechDateRange(
                              transaction.sales_from,
                              transaction.sales_to,
                          )
                        : '—'
                }}
            </p>
            <p
                v-if="automaticSource(transaction)"
                class="mt-2 text-xs text-on-surface-variant"
            >
                {{
                    t(
                        `bank_statements.suggestions.${automaticSource(transaction)}`,
                    )
                }}
            </p>
            <div
                v-if="
                    ['wolt', 'bolt'].includes(transaction.category) &&
                    ['review', 'confirmed'].includes(props.statement.status)
                "
                class="mt-2 space-y-1 text-xs"
            >
                <Button
                    variant="secondary"
                    size="compact"
                    :loading="requests.has(transaction)"
                    @click="recommendPeriod(transaction)"
                    >{{ t('bank_statements.suggestions.recommend') }}</Button
                >
                <p
                    v-if="
                        recommendationStale(transaction) &&
                        candidatesFor(transaction).length
                    "
                >
                    {{ t('bank_statements.suggestions.stale') }}
                </p>
                <p v-if="!props.statement.editable">
                    {{ t('bank_statements.suggestions.reopen') }}
                </p>
            </div>
            <section
                data-period-suggestions
                v-if="candidatesFor(transaction).length"
                class="mt-2 text-xs"
            >
                <h4 class="font-semibold">
                    {{ t('bank_statements.suggestions.title') }}
                </h4>
                <div
                    v-for="candidate in candidatesFor(transaction)"
                    :key="`${candidate.from}-${candidate.to}`"
                    class="mt-2 space-y-1"
                >
                    <p>
                        {{ formatCzechDateRange(candidate.from, candidate.to) }}
                    </p>
                    <div>
                        {{ t('bank_statements.transaction.expected') }}:
                        <PayoutEstimate
                            :expected="candidate.expected"
                            :fees="candidate.fees"
                            :range="candidate.range"
                        />
                        <template v-if="!candidate.range">
                            · Δ
                            {{ formatMoney(candidate.difference) }}</template
                        >
                    </div>
                    <p>
                        {{
                            t(
                                `bank_statements.suggestions.source_${candidate.source}`,
                            )
                        }}
                    </p>
                    <p v-if="candidate.reason">
                        {{ t(`bank_statements.reasons.${candidate.reason}`) }}
                    </p>
                    <Button
                        type="button"
                        variant="secondary"
                        size="compact"
                        :disabled="
                            candidate.reason !== null ||
                            recommendationStale(transaction) ||
                            !props.statement.editable
                        "
                        @click="applyCandidate(transaction, candidate)"
                        >{{ t('bank_statements.suggestions.use') }}</Button
                    >
                </div>
            </section>
        </div>
        <div>
            <h3 class="font-semibold">
                {{ t('bank_statements.transaction.expected') }}
            </h3>
            <p v-if="isPending(transaction)">
                {{ t('bank_statements.result.pending') }}
            </p>
            <details
                v-if="resultFor(transaction)"
                class="my-2 rounded-lg bg-surface-container-low p-3 text-sm"
            >
                <summary class="cursor-pointer font-medium text-primary">
                    {{ t('workflow.calculation') }}
                </summary>
                <p class="my-2">
                    {{ t('bank_statements.transaction.actual') }}
                    <strong>{{
                        formatMoney(resultFor(transaction)?.actual)
                    }}</strong>
                </p>
                <p>
                    {{
                        t(
                            resultFor(transaction)?.pairing === 'excluded'
                                ? 'workflow.excluded'
                                : resultFor(transaction)?.pairing ===
                                    'unresolved'
                                  ? 'workflow.unmatched'
                                  : resultFor(transaction)?.range
                                    ? 'workflow.range'
                                    : 'workflow.comparison',
                        )
                    }}
                </p>
                <Link
                    v-if="resultFor(transaction)?.pairing === 'unresolved'"
                    :href="route('statements.index')"
                    class="text-primary underline"
                    >{{ t('workflow.sources') }}</Link
                >
                <PayoutEstimate
                    :expected="resultFor(transaction)?.expected"
                    :fees="resultFor(transaction)?.fees"
                    :range="resultFor(transaction)?.range"
                />
                <p
                    v-if="
                        !resultFor(transaction)?.range &&
                        resultFor(transaction)?.difference != null
                    "
                    class="text-sm"
                >
                    {{ t('statements.receipts.difference') }}:
                    {{ formatMoney(resultFor(transaction)?.difference) }}
                </p>
                <p
                    v-if="
                        !resultFor(transaction)?.range &&
                        resultFor(transaction)?.tolerance
                    "
                    class="mt-1 text-xs text-on-surface-variant"
                >
                    {{
                        t('bank_statements.tolerance', {
                            amount: formatMoney(
                                resultFor(transaction)?.tolerance,
                            ),
                        })
                    }}
                </p>
                <p
                    v-if="reasonFor(transaction)"
                    class="mt-1 text-xs text-on-surface-variant"
                >
                    {{ t(`bank_statements.reasons.${reasonFor(transaction)}`) }}
                </p>
                <MarketplaceFeeBreakdown
                    inline
                    :fees="resultFor(transaction)?.fees"
                />
            </details>
        </div>
        <details v-if="transaction.review_note">
            <summary class="cursor-pointer text-sm">
                {{ t('bank_statements.transaction.extraction_note') }}
            </summary>
            <p
                v-if="transaction.review_note"
                class="mt-1 text-[10px] text-amber-700"
            >
                {{ transaction.review_note }}
            </p>
        </details>
    </Modal>
</template>

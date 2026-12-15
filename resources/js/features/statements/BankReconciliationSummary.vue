<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import Card from '@/components/ui/Card.vue';
import Badge from '@/components/ui/Badge.vue';
import Button from '@/components/ui/Button.vue';
import { Link } from '@inertiajs/vue3';
import { useRoute } from '@/composables/useRoute';
import type { StatementEditorProps } from './useStatementEditor';
const route = useRoute();
const props = defineProps<{
    reconciliation: StatementEditorProps['bank_reconciliation'];
    hasPendingReceipts: boolean;
}>();
const { t } = useI18n();
</script>
<template>
    <Card v-if="props.reconciliation" padded>
        <div
            class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
        >
            <div>
                <div class="flex items-center gap-2">
                    <h2
                        class="font-heading text-base font-bold text-on-surface"
                    >
                        {{ t('statements.bank_control.title') }}
                    </h2>
                    <Badge
                        :variant="
                            props.reconciliation.status === 'confirmed' &&
                            !hasPendingReceipts
                                ? 'success'
                                : props.reconciliation.status === 'failed'
                                  ? 'danger'
                                  : props.reconciliation.status === 'review'
                                    ? 'warning'
                                    : 'neutral'
                        "
                    >
                        {{
                            t(
                                `bank_statements.status.${props.reconciliation.status}`,
                            )
                        }}
                    </Badge>
                </div>
                <p class="mt-1 text-xs text-on-surface-variant">
                    <template
                        v-if="
                            props.reconciliation.status === 'confirmed' &&
                            !hasPendingReceipts
                        "
                    >
                        {{
                            t('statements.bank_control.summary', {
                                within_estimate: 0,
                                outside_estimate: 0,
                                ...props.reconciliation.counts,
                                paired: props.reconciliation.paired_count,
                            })
                        }}
                    </template>
                    <span v-if="hasPendingReceipts" class="block">{{
                        t('statements.receipts.pending_description')
                    }}</span>
                    <span class="block">{{
                        t('statements.bank_control.description')
                    }}</span>
                </p>
            </div>
            <Link
                :href="
                    props.reconciliation.statement_id
                        ? route('bank-statements.show', {
                              bankStatement: props.reconciliation.statement_id,
                          })
                        : route('bank-statements.index')
                "
            >
                <Button variant="secondary" size="compact">
                    {{ t('statements.bank_control.action') }} →
                </Button>
            </Link>
        </div>
    </Card>
</template>

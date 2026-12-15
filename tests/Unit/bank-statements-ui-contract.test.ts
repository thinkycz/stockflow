import { workflowSource } from './helpers/workflow-source';
import { resolve } from 'node:path';
import { describe, expect, test } from 'vitest';

const indexPage = workflowSource(
    resolve(process.cwd(), 'resources/js/pages/bank-statements/Index.vue'),
    'utf8',
);
const detailPage = workflowSource(
    resolve(process.cwd(), 'resources/js/pages/bank-statements/Show.vue'),
    'utf8',
);
const statementsPage = workflowSource(
    resolve(process.cwd(), 'resources/js/pages/statements/Index.vue'),
    'utf8',
);

describe('bank statement ui contract', () => {
    test('upload omits the removed notice and only accepts PDF', () => {
        expect(indexPage).not.toContain('external_ai_notice');
        expect(indexPage).toContain('accept="application/pdf,.pdf"');
        expect(indexPage).toContain('forceFormData: true');
    });

    test('detail polls partial props until a terminal state', () => {
        expect(detailPage).toContain(
            "only: ['statement', 'transactions', 'reconciliation']",
        );
        expect(detailPage).toContain('if (terminal) stopPolling()');
        expect(detailPage).toContain('onUnmounted(stopPolling)');
    });

    test('review supports filtering and adding or removing movements', () => {
        expect(detailPage).toContain('const visibleRows = computed');
        expect(detailPage).toContain('function addRow(): void');
        expect(detailPage).toContain('function removeRow(index: number): void');
        expect(detailPage).toContain('v-if="props.statement.editable"');
    });

    test('all mutations surface action errors and field errors at the correct scope', () => {
        expect(detailPage.match(/withActionErrorToast\(/g)).toHaveLength(5);
        expect(detailPage).toContain(
            "const statementError = computed(() => errorFor('statement'))",
        );
        expect(detailPage).toContain('v-if="statementError"');
        expect(detailPage).toContain(
            'return errorFor(`transactions.${index}.${field}`)',
        );
        expect(detailPage).toMatch(/transactionError\(\s*index,\s*'amount'/);
    });

    test('inactive-store history cannot expose mutation actions', () => {
        expect(detailPage).toContain('props.statement.store_active &&');
        expect(detailPage).toContain('v-if="props.statement.editable"');
    });

    test('monthly statements page exposes the compact bank control panel', () => {
        expect(statementsPage).toContain('props.bank_reconciliation');
        const summary = workflowSource(
            resolve(
                process.cwd(),
                'resources/js/features/statements/BankReconciliationSummary.vue',
            ),
        );
        expect(statementsPage).toContain('<BankReconciliationSummary');
        expect(summary).toContain('statements.bank_control.summary');
        expect(summary).toContain("route('bank-statements.show'");
    });
});

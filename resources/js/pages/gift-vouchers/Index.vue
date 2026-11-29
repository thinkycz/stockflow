<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    Archive,
    Ban,
    Plus,
    Printer,
    RotateCcw,
    Search,
    Settings,
    TicketCheck,
} from '@lucide/vue';
import Button from '@/components/ui/Button.vue';
import Badge from '@/components/ui/Badge.vue';
import Card from '@/components/ui/Card.vue';
import DataTable from '@/components/ui/DataTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Pagination from '@/components/ui/Pagination.vue';
import Select from '@/components/ui/Select.vue';
import FilterField from '@/components/ui/FilterField.vue';
import SearchFilter from '@/components/ui/SearchFilter.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDate, formatDateTime, formatMoney } from '@/lib/format';
import type { GiftVoucherStatus } from '@/features/gift-vouchers/types';
import {
    useVoucherList,
    type VoucherListProps,
} from '@/features/gift-vouchers/useVoucherList';

const props = defineProps<VoucherListProps>();
const {
    t,
    route,
    filtering,
    filterStatus,
    filterSearch,
    statusOptions,
    applyFilters,
    openPrint,
    archiveBatch,
    archivingBatch,
    voidVoucher,
    reverseVoucher,
    statusVariant,
} = useVoucherList(props);
</script>
<template>
    <AppLayout
        :title="
            t(archived ? 'gift_vouchers.archive.title' : 'gift_vouchers.title')
        "
    >
        <div class="flex flex-col gap-6">
            <PageHeader
                :title="
                    t(
                        archived
                            ? 'gift_vouchers.archive.title'
                            : 'gift_vouchers.title',
                    )
                "
                :subtitle="archived ? undefined : t('gift_vouchers.subtitle')"
            >
                <template #actions>
                    <div class="flex flex-wrap items-center gap-2">
                        <Link
                            :href="
                                route(
                                    'gift-vouchers.index',
                                    archived ? {} : { archived: 1 },
                                )
                            "
                        >
                            <Button variant="secondary">
                                <Archive :size="14" />
                                {{
                                    t(
                                        archived
                                            ? 'gift_vouchers.back_to_overview'
                                            : 'gift_vouchers.tabs.archive',
                                    )
                                }}
                            </Button>
                        </Link>
                        <Link :href="route('gift-vouchers.redeem-page')">
                            <Button variant="secondary">
                                <TicketCheck :size="14" />{{
                                    t('gift_vouchers.tabs.redeem')
                                }}</Button
                            >
                        </Link>
                        <div class="flex items-center gap-2">
                            <Link :href="route('gift-voucher-batches.create')">
                                <Button>
                                    <Plus :size="14" />{{
                                        t('gift_vouchers.issue.title')
                                    }}</Button
                                >
                            </Link>
                            <Link :href="route('gift-voucher-settings.edit')">
                                <Button variant="secondary">
                                    <Settings :size="14" />{{
                                        t('gift_vouchers.tabs.settings')
                                    }}</Button
                                >
                            </Link>
                        </div>
                    </div>
                </template>
            </PageHeader>
            <section class="space-y-5">
                <Card class="flex flex-col gap-4 lg:flex-row lg:items-end">
                    <SearchFilter
                        id="voucher_search"
                        v-model="filterSearch"
                        :label="t('gift_vouchers.filters.code')"
                        :placeholder="
                            t('gift_vouchers.filters.code_placeholder')
                        "
                        :busy="filtering"
                        class="lg:flex-1"
                    />
                    <FilterField
                        for="voucher_status"
                        :label="t('gift_vouchers.filters.status')"
                        class="lg:w-48"
                    >
                        <Select
                            id="voucher_status"
                            v-model="filterStatus"
                            :options="statusOptions"
                        />
                    </FilterField>
                    <Button variant="secondary" @click="applyFilters">
                        <Search :size="15" />
                        {{ t('common.search') }}
                    </Button>
                </Card>

                <EmptyState
                    v-if="batches.length === 0"
                    :title="
                        t(
                            archived
                                ? 'gift_vouchers.archive.empty'
                                : 'gift_vouchers.empty.title',
                        )
                    "
                    :description="
                        archived
                            ? undefined
                            : t('gift_vouchers.empty.description')
                    "
                />

                <Card
                    v-for="batch in batches"
                    v-else
                    :key="batch.id"
                    class="space-y-5"
                >
                    <div
                        class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between"
                    >
                        <div>
                            <p
                                class="font-mono text-[10px] font-semibold tracking-wider text-on-surface-variant uppercase"
                            >
                                {{
                                    t('gift_vouchers.batch_number', {
                                        id: batch.id,
                                    })
                                }}
                            </p>
                            <div
                                class="mt-1 flex flex-wrap items-baseline gap-3"
                            >
                                <h2
                                    class="font-heading text-xl font-bold text-on-surface"
                                >
                                    {{ formatMoney(batch.amount) }}
                                </h2>
                                <span class="text-xs text-on-surface-variant">
                                    {{
                                        t('gift_vouchers.batch_count', {
                                            count: batch.quantity,
                                        })
                                    }}
                                    · {{ formatDate(batch.created_at) }}
                                </span>
                            </div>
                            <div class="mt-3 flex flex-wrap gap-2">
                                <Badge
                                    v-for="statusName in [
                                        'active',
                                        'redeemed',
                                        'expired',
                                        'voided',
                                    ] as GiftVoucherStatus[]"
                                    :key="statusName"
                                    :variant="statusVariant(statusName)"
                                >
                                    {{
                                        t('gift_vouchers.status.' + statusName)
                                    }}:
                                    {{ batch.counts[statusName] }}
                                </Badge>
                            </div>
                            <p
                                v-if="batch.archived_at"
                                class="mt-2 text-xs text-on-surface-variant"
                            >
                                {{
                                    t('gift_vouchers.archive.archived_at', {
                                        date: formatDateTime(batch.archived_at),
                                    })
                                }}
                            </p>
                        </div>
                        <div v-if="!archived" class="flex flex-wrap gap-2">
                            <Button
                                v-if="batch.counts.active > 0"
                                variant="secondary"
                                @click="
                                    openPrint(
                                        route(
                                            'gift-voucher-batches.print',
                                            batch.id,
                                        ),
                                    )
                                "
                            >
                                <Printer :size="15" />
                                {{ t('gift_vouchers.actions.print_active') }}
                            </Button>
                            <Button
                                variant="secondary"
                                :disabled="archivingBatch !== null"
                                @click="archiveBatch(batch)"
                            >
                                <Archive :size="15" />
                                {{ t('gift_vouchers.actions.archive_batch') }}
                            </Button>
                        </div>
                    </div>

                    <DataTable v-if="batch.vouchers.length" density="compact">
                        <thead>
                            <tr>
                                <th>{{ t('gift_vouchers.code') }}</th>
                                <th>{{ t('gift_vouchers.columns.status') }}</th>
                                <th>
                                    {{ t('gift_vouchers.columns.redeemed_at') }}
                                </th>
                                <th class="w-0">
                                    {{
                                        t(
                                            archived
                                                ? 'gift_vouchers.archive.history'
                                                : 'gift_vouchers.columns.actions',
                                        )
                                    }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="voucher in batch.vouchers"
                                :key="voucher.id"
                            >
                                <td
                                    :data-label="t('gift_vouchers.code')"
                                    class="font-mono font-semibold tracking-wider"
                                >
                                    {{ voucher.code }}
                                </td>
                                <td
                                    :data-label="
                                        t('gift_vouchers.columns.status')
                                    "
                                >
                                    <Badge
                                        :variant="statusVariant(voucher.status)"
                                    >
                                        {{
                                            t(
                                                'gift_vouchers.status.' +
                                                    voucher.status,
                                            )
                                        }}
                                    </Badge>
                                </td>
                                <td
                                    :data-label="
                                        t('gift_vouchers.columns.redeemed_at')
                                    "
                                >
                                    {{
                                        voucher.redeemed_at
                                            ? formatDateTime(
                                                  voucher.redeemed_at,
                                              )
                                            : '—'
                                    }}
                                </td>
                                <td
                                    :data-label="
                                        t(
                                            archived
                                                ? 'gift_vouchers.archive.history'
                                                : 'gift_vouchers.columns.actions',
                                        )
                                    "
                                >
                                    <details v-if="archived">
                                        <summary class="cursor-pointer">
                                            {{
                                                t(
                                                    'gift_vouchers.archive.history',
                                                )
                                            }}
                                        </summary>
                                        <ul class="mt-2 space-y-1">
                                            <li
                                                v-for="event in voucher.events"
                                                :key="event.id"
                                            >
                                                {{
                                                    t(
                                                        'gift_vouchers.archive.events.' +
                                                            event.type,
                                                    )
                                                }}
                                                ·
                                                {{
                                                    formatDateTime(
                                                        event.created_at,
                                                    )
                                                }}
                                                <span v-if="event.reason">
                                                    · {{ event.reason }}</span
                                                >
                                            </li>
                                        </ul>
                                    </details>
                                    <div v-else class="flex items-center gap-1">
                                        <Button
                                            v-if="voucher.status === 'active'"
                                            variant="ghost"
                                            size="icon"
                                            :aria-label="
                                                t('gift_vouchers.actions.print')
                                            "
                                            @click="
                                                openPrint(
                                                    route(
                                                        'gift-vouchers.print',
                                                        voucher.id,
                                                    ),
                                                )
                                            "
                                        >
                                            <Printer :size="14" />
                                        </Button>
                                        <Button
                                            v-if="voucher.status === 'active'"
                                            variant="ghost"
                                            size="icon"
                                            :aria-label="
                                                t('gift_vouchers.actions.void')
                                            "
                                            @click="voidVoucher(voucher)"
                                        >
                                            <Ban :size="14" />
                                        </Button>
                                        <Button
                                            v-if="voucher.status === 'redeemed'"
                                            variant="ghost"
                                            size="icon"
                                            :aria-label="
                                                t(
                                                    'gift_vouchers.actions.reverse',
                                                )
                                            "
                                            @click="reverseVoucher(voucher)"
                                        >
                                            <RotateCcw :size="14" />
                                        </Button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </DataTable>
                </Card>
                <Pagination
                    :current-page="batch_pagination.current_page"
                    :last-page="batch_pagination.last_page"
                    :total="batch_pagination.total"
                    :per-page="batch_pagination.per_page"
                    :base-url="route('gift-vouchers.index')"
                    :query-params="{
                        archived: archived ? 1 : undefined,
                        search: filters.search ?? undefined,
                        status: filters.status ?? undefined,
                    }"
                />
            </section>
        </div>
    </AppLayout>
</template>

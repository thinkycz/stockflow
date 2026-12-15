<script setup lang="ts">
import Pagination from './Pagination.vue';
export type HistoryPage = {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
};
defineProps<{
    page: HistoryPage;
    baseUrl: string;
    filters: Record<string, string | number | null>;
}>();
</script>
<template>
    <Pagination
        :current-page="page.current_page"
        :last-page="page.last_page"
        :total="page.total"
        :per-page="page.per_page"
        :base-url="baseUrl"
        :query-params="filters"
    />
</template>

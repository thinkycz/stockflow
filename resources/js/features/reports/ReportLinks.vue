<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { useRoute } from '@/composables/useRoute';
defineProps<{ current: string }>();
const route = useRoute(),
    { t } = useI18n();
</script>
<template>
    <nav
        class="flex flex-wrap gap-2 text-sm font-medium"
        :aria-label="t('reports.title')"
    >
        <Link
            v-for="name in ['index', 'variance', 'stores', 'exceptions']"
            :key="name"
            :href="route('reports.' + name)"
            :aria-current="current === name ? 'page' : undefined"
            class="rounded-lg px-3 py-2 text-primary hover:bg-primary/10"
            :class="{ 'bg-primary/10': current === name }"
            >{{
                name === 'index' ? t('reports.title') : t('management.' + name)
            }}</Link
        >
    </nav>
</template>

<script setup lang="ts">
import { cn } from '@/lib/utils';

withDefaults(
    defineProps<{
        title: string;
        subtitle?: string;
        class?: string;
    }>(),
    {
        subtitle: '',
        class: '',
    },
);
</script>

<template>
    <header
        :class="
            cn(
                'flex flex-col gap-3 lg:flex-row lg:flex-wrap lg:items-end lg:justify-between',
                $props.class,
            )
        "
    >
        <div class="min-w-0 lg:flex-1 lg:basis-60">
            <slot name="before" />
            <h1
                class="font-heading text-2xl font-bold tracking-tight text-on-surface"
            >
                {{ title }}
            </h1>
            <p v-if="subtitle" class="mt-1 text-sm text-on-surface-variant">
                {{ subtitle }}
            </p>
            <slot name="context" />
        </div>
        <div
            v-if="$slots.actions"
            class="flex min-w-0 max-w-full flex-wrap items-center gap-2"
        >
            <slot name="actions" />
        </div>
        <div
            v-if="$slots.filters"
            class="flex w-full flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-end"
        >
            <slot name="filters" />
        </div>
    </header>
</template>

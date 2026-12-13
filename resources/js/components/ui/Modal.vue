<script setup lang="ts">
import { X } from '@lucide/vue';
import { nextTick, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import Button from '@/components/ui/Button.vue';
import { registerModal } from '@/lib/modal-stack';
import { cn } from '@/lib/utils';

const props = withDefaults(
    defineProps<{
        open: boolean;
        title?: string;
        class?: string;
        bodyClass?: string;
        closeOnBackdrop?: boolean;
        dismissible?: boolean;
        layer?: 'default' | 'alert';
        size?: 'sm' | 'md' | 'lg' | 'full';
    }>(),
    {
        title: '',
        class: '',
        bodyClass: '',
        closeOnBackdrop: true,
        dismissible: true,
        layer: 'default',
        size: 'md',
    },
);

const emit = defineEmits<{
    close: [];
}>();

const { t } = useI18n();
const panel = ref<HTMLElement | null>(null);
const titleId = `modal-title-${useId()}`;
const sizes = {
    sm: 'max-w-sm',
    md: 'max-w-lg',
    lg: 'max-w-3xl',
    full: 'max-w-[calc(100vw-2rem)]',
};
function focusable(): HTMLElement[] {
    if (panel.value === null) return [];
    return Array.from(
        panel.value.querySelectorAll<HTMLElement>(
            'button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), a[href], [tabindex]:not([tabindex="-1"])',
        ),
    ).filter(
        (element) =>
            element.tabIndex >= 0 &&
            element.getClientRects().length > 0 &&
            !element.closest('[inert]'),
    );
}

function close(): void {
    if (props.dismissible) emit('close');
}

function onKeydown(e: KeyboardEvent): void {
    if (e.key === 'Escape' && props.open) {
        e.preventDefault();
        close();
        return;
    }
    if (e.key === 'Tab' && props.open) {
        const elements = focusable();
        if (elements.length === 0) {
            e.preventDefault();
            panel.value?.focus();
            return;
        }
        const first = elements[0];
        const last = elements[elements.length - 1];
        if (
            !panel.value?.contains(document.activeElement) ||
            document.activeElement === panel.value
        ) {
            e.preventDefault();
            (e.shiftKey ? last : first)?.focus();
        } else if (e.shiftKey && document.activeElement === first) {
            e.preventDefault();
            last?.focus();
        } else if (!e.shiftKey && document.activeElement === last) {
            e.preventDefault();
            first?.focus();
        }
    }
}

watch(
    () => props.open,
    (isOpen, _, onCleanup) => {
        if (!isOpen) return;
        const previousFocus =
            document.activeElement instanceof HTMLElement
                ? document.activeElement
                : null;
        const unregister = registerModal(onKeydown);
        let active = true;
        onCleanup(() => {
            active = false;
            if (unregister()) previousFocus?.focus({ preventScroll: true });
        });
        void nextTick(() => {
            if (!active) return;
            const elements = focusable();
            (
                elements.find((el) => el.hasAttribute('autofocus')) ??
                elements[0] ??
                panel.value
            )?.focus({ preventScroll: true });
        });
    },
    { immediate: true },
);
</script>

<template>
    <Teleport to="body">
        <div
            v-if="open"
            :class="[
                'fixed inset-0 flex items-center justify-center p-4',
                layer === 'alert' ? 'z-[60]' : 'z-50',
            ]"
        >
            <div
                class="absolute inset-0 bg-black/40 backdrop-blur-sm"
                @click="closeOnBackdrop ? close() : undefined"
            />
            <div
                ref="panel"
                role="dialog"
                aria-modal="true"
                :aria-labelledby="title ? titleId : undefined"
                tabindex="-1"
                :class="
                    cn(
                        'relative z-10 flex max-h-[calc(100dvh-2rem)] flex-col w-full max-w-lg rounded-2xl border border-outline-glass bg-surface-container-lowest shadow-xl',
                        sizes[size],
                        $props.class,
                    )
                "
            >
                <div
                    v-if="title || $slots.header"
                    class="flex shrink-0 items-center justify-between gap-2 border-b border-outline-glass px-4 sm:px-6 py-4"
                >
                    <slot name="header">
                        <h2
                            :id="titleId"
                            class="font-heading text-lg font-bold tracking-tight text-on-surface"
                        >
                            {{ title }}
                        </h2>
                    </slot>
                    <Button
                        v-if="dismissible"
                        size="icon-sm"
                        variant="ghost"
                        class="rounded-lg"
                        :aria-label="t('nav.close')"
                        @click="close"
                    >
                        <X :size="16" />
                    </Button>
                </div>
                <div
                    :class="
                        cn(
                            'min-h-0 overflow-y-auto overscroll-contain px-4 sm:px-6 py-4',
                            bodyClass,
                        )
                    "
                >
                    <slot />
                </div>
                <div
                    v-if="$slots.footer"
                    class="flex shrink-0 flex-wrap items-center justify-end gap-2 border-t border-outline-glass px-4 sm:px-6 py-4"
                >
                    <slot name="footer" />
                </div>
            </div>
        </div>
    </Teleport>
</template>

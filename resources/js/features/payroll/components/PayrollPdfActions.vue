<script setup lang="ts">
import Button from '@/components/ui/Button.vue';
import { onMounted, onUnmounted, ref, shallowRef } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps<{ href: string; filename: string }>();

const { t } = useI18n();
const shareData = shallowRef<ShareData | null>(null);
const loadState = ref<'loading' | 'ready' | 'error'>('loading');
const shareFailed = ref(false);
const abort = new AbortController();

async function preparePdf(): Promise<void> {
    loadState.value = 'loading';

    try {
        const response = await fetch(props.href, {
            headers: { Accept: 'application/pdf' },
            cache: 'no-store',
            redirect: 'error',
            signal: abort.signal,
        });
        if (
            !response.ok ||
            response.headers.get('Content-Type')?.split(';')[0] !==
                'application/pdf'
        ) {
            throw new Error('Expected a PDF response.');
        }

        const file = new File([await response.blob()], props.filename, {
            type: 'application/pdf',
        });
        const data = { files: [file] };
        if (
            typeof navigator.share === 'function' &&
            navigator.canShare?.(data)
        ) {
            shareData.value = data;
        }
        loadState.value = 'ready';
    } catch {
        if (!abort.signal.aborted) loadState.value = 'error';
    }
}

async function sharePdf(): Promise<void> {
    if (!shareData.value) return;
    shareFailed.value = false;

    try {
        await navigator.share(shareData.value);
    } catch (error) {
        if (!(error instanceof DOMException && error.name === 'AbortError')) {
            shareFailed.value = true;
        }
    }
}

onMounted(preparePdf);
onUnmounted(() => abort.abort());
</script>

<template>
    <div class="space-y-2">
        <p v-if="loadState === 'loading'" role="status" class="text-sm">
            {{ t('payroll.pdf_preparing') }}
        </p>
        <p v-else-if="loadState === 'error'" role="alert" class="text-sm">
            {{ t('payroll.pdf_load_failed') }}
        </p>
        <p v-else-if="shareFailed" role="alert" class="text-sm">
            {{ t('payroll.pdf_share_failed') }}
        </p>
        <div class="flex flex-wrap items-center gap-3">
            <Button
                v-if="loadState === 'error'"
                size="compact"
                @click="preparePdf"
            >
                {{ t('payroll.pdf_retry') }}
            </Button>
            <Button v-if="shareData" size="compact" @click="sharePdf">
                {{ t('payroll.pdf_share') }}
            </Button>
            <a
                :href="href"
                :download="filename"
                class="text-sm font-semibold text-primary underline"
            >
                {{ t('payroll.pdf_download') }}
            </a>
        </div>
    </div>
</template>

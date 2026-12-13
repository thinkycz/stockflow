<script setup lang="ts">
import { useShiftSharing } from '@/features/shifts/useShiftSharing';
import { Check, Link2, Plus, Trash2 } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import Button from '@/components/ui/Button.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import FieldError from '@/components/ui/FieldError.vue';
import Input from '@/components/ui/Input.vue';
import Label from '@/components/ui/Label.vue';
import Modal from '@/components/ui/Modal.vue';
import { formatDateTime } from '@/lib/format';

import type { ShiftShareLink } from '@/features/shifts/scheduling-types';

const props = defineProps<{
    state: ReturnType<typeof useShiftSharing>;
    shift_share_links?: ShiftShareLink[];
}>();
const { t } = useI18n();
const {
    shareLinksModalOpen,
    copyingShareLinkId,
    copiedShareLinkId,
    shareLinkError,
    shareLinkForm,
    closeShareLinksModal,
    submitShareLink,
    copyShareLink,
    deleteShareLink,
} = props.state;
</script>
<template>
    <Modal
        :open="shareLinksModalOpen"
        :title="t('shifts.public_links.title')"
        size="lg"
        @close="closeShareLinksModal"
    >
        <div class="space-y-5">
            <EmptyState
                v-if="(shift_share_links?.length ?? 0) === 0"
                :title="t('shifts.public_links.empty')"
                :description="t('shifts.public_links.empty_description')"
                density="compact"
            />
            <div v-else class="space-y-2">
                <div
                    v-for="link in shift_share_links ?? []"
                    :key="link.id"
                    class="flex flex-col gap-3 rounded-xl border border-outline-glass px-4 py-3 sm:flex-row sm:items-center sm:justify-between"
                >
                    <div class="min-w-0">
                        <p class="truncate font-semibold text-on-surface">
                            {{ link.name }}
                        </p>
                        <p class="text-xs text-on-surface-variant">
                            {{
                                t('shifts.public_links.created_at', {
                                    date: formatDateTime(link.created_at),
                                })
                            }}
                        </p>
                    </div>
                    <div class="flex shrink-0 items-center gap-1">
                        <Button
                            variant="secondary"
                            size="compact"
                            type="button"
                            :loading="copyingShareLinkId === link.id"
                            :loading-label="t('common.loading')"
                            @click="copyShareLink(link)"
                        >
                            <Check
                                v-if="copiedShareLinkId === link.id"
                                :size="14"
                            />
                            <Link2 v-else :size="14" />
                            {{
                                copiedShareLinkId === link.id
                                    ? t('shifts.public_links.copied')
                                    : t('shifts.public_links.copy')
                            }}
                        </Button>
                        <Button
                            variant="ghost"
                            size="icon-sm"
                            type="button"
                            :aria-label="t('common.delete')"
                            @click="deleteShareLink(link)"
                        >
                            <Trash2 :size="14" />
                        </Button>
                    </div>
                </div>
            </div>

            <p v-if="shareLinkError" class="text-xs text-error-red">
                {{ shareLinkError }}
            </p>

            <form class="space-y-4" @submit.prevent="submitShareLink">
                <h3
                    class="text-xs font-semibold uppercase text-on-surface-variant"
                >
                    {{ t('shifts.public_links.add') }}
                </h3>
                <div class="space-y-2">
                    <Label for="share_link_name" :required="true">{{
                        t('shifts.public_links.name')
                    }}</Label>
                    <Input
                        id="share_link_name"
                        v-model="shareLinkForm.name"
                        type="text"
                        maxlength="100"
                        required
                    />
                    <FieldError :message="shareLinkForm.errors.name" />
                </div>
                <p class="text-xs text-on-surface-variant">
                    {{ t('shifts.public_links.delete_warning') }}
                </p>
                <div
                    class="flex justify-end border-t border-outline-glass pt-4"
                >
                    <Button
                        type="submit"
                        :loading="shareLinkForm.processing"
                        :loading-label="t('common.saving')"
                    >
                        <Plus :size="14" />
                        {{ t('shifts.public_links.create') }}
                    </Button>
                </div>
            </form>
        </div>
    </Modal>
</template>

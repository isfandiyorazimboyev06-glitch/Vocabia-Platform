<script setup lang="ts">
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

// A styled confirmation instead of the browser's pop-up
// (docs/features/ux-improvements.md #6).
withDefaults(
    defineProps<{
        title: string;
        description: string;
        confirmLabel: string;
        destructive?: boolean;
    }>(),
    { destructive: false },
);
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ confirm: [] }>();

function confirm(): void {
    open.value = false;
    emit('confirm');
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent data-test="confirm-dialog">
            <DialogHeader>
                <DialogTitle>{{ title }}</DialogTitle>
                <DialogDescription>{{ description }}</DialogDescription>
            </DialogHeader>
            <DialogFooter>
                <Button variant="outline" @click="open = false">Cancel</Button>
                <Button
                    :variant="destructive ? 'destructive' : 'default'"
                    data-test="confirm-dialog-confirm"
                    @click="confirm"
                    >{{ confirmLabel }}</Button
                >
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>

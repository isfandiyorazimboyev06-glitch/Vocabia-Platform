<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { publish } from '@/routes/studio/quizzes';

// Publish dialog (PRD §5): the creator chooses Listed (on Explore) or Unlisted (link
// only) on every publish. If the quiz isn't ready, the server lists what to fix.
const props = defineProps<{
    quizId: number;
    title: string;
    disabled?: boolean;
    label?: string;
}>();

const open = ref(false);
const form = useForm<{ is_listed: boolean | null }>({ is_listed: null });
const problems = computed(() => Object.values(form.errors));

function submit(): void {
    form.post(publish(props.quizId).url, {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
            form.reset();
        },
    });
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogTrigger :as-child="true">
            <Button size="sm" :disabled="disabled" data-test="publish-button">
                {{ label ?? 'Publish' }}
            </Button>
        </DialogTrigger>
        <DialogContent>
            <DialogHeader>
                <DialogTitle>Publish “{{ title }}”</DialogTitle>
                <DialogDescription>
                    A published quiz can’t be edited. To change it later,
                    duplicate it as a new draft.
                </DialogDescription>
            </DialogHeader>

            <fieldset class="space-y-2">
                <legend class="text-sm font-medium">Visibility</legend>
                <label class="flex items-center gap-2 text-sm">
                    <input
                        v-model="form.is_listed"
                        type="radio"
                        name="is_listed"
                        :value="true"
                        class="size-4 accent-primary"
                    />
                    Listed (on Explore)
                </label>
                <label class="flex items-center gap-2 text-sm">
                    <input
                        v-model="form.is_listed"
                        type="radio"
                        name="is_listed"
                        :value="false"
                        class="size-4 accent-primary"
                    />
                    Unlisted (link only)
                </label>
            </fieldset>

            <div
                v-if="problems.length"
                class="rounded-md border border-destructive/50 p-3 text-sm"
                role="alert"
            >
                <p class="mb-1 font-medium">Fix these before publishing:</p>
                <ul
                    class="list-disc space-y-0.5 pl-5 text-red-600 dark:text-red-500"
                >
                    <li v-for="problem in problems" :key="problem">
                        {{ problem }}
                    </li>
                </ul>
            </div>

            <DialogFooter>
                <Button
                    :disabled="form.processing || form.is_listed === null"
                    @click="submit"
                >
                    Publish
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>

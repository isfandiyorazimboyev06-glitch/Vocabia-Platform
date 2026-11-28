<script setup lang="ts">
import { Trash2 } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { QuestionDraft } from '@/types';

// One question: prompt (≤200), exactly 4 options (≤80 each), one marked correct (PRD §4).
const question = defineModel<QuestionDraft>({ required: true });

defineProps<{
    index: number;
    errors: Record<string, string>;
}>();

defineEmits<{ remove: [] }>();
</script>

<template>
    <fieldset
        class="space-y-3 rounded-lg border p-4"
        :data-test="`question-${index}`"
    >
        <div class="flex items-center justify-between">
            <legend class="font-medium">Question {{ index + 1 }}</legend>
            <Button
                type="button"
                variant="ghost"
                size="sm"
                :aria-label="`Remove question ${index + 1}`"
                @click="$emit('remove')"
            >
                <Trash2 class="size-4" />
            </Button>
        </div>

        <div class="space-y-1.5">
            <Label :for="`q${index}-prompt`">Prompt</Label>
            <Input
                :id="`q${index}-prompt`"
                v-model="question.prompt"
                maxlength="200"
            />
            <InputError :message="errors[`questions.${index}.prompt`]" />
        </div>

        <div class="space-y-2">
            <p class="text-sm font-medium">Options (mark the correct one)</p>
            <div
                v-for="(_, option) in question.options"
                :key="option"
                class="flex items-center gap-2"
            >
                <input
                    :id="`q${index}-correct-${option}`"
                    v-model="question.correct_option_index"
                    type="radio"
                    :name="`q${index}-correct`"
                    :value="option"
                    class="size-4 accent-primary"
                    :aria-label="`Option ${option + 1} is correct`"
                />
                <Input
                    v-model="question.options[option]"
                    maxlength="80"
                    :aria-label="`Option ${option + 1}`"
                />
            </div>
            <InputError :message="errors[`questions.${index}.options`]" />
            <InputError
                v-for="option in 4"
                :key="option"
                :message="errors[`questions.${index}.options.${option - 1}`]"
            />
            <InputError
                :message="errors[`questions.${index}.correct_option_index`]"
            />
        </div>
    </fieldset>
</template>

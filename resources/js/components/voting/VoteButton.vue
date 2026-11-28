<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { ThumbsUp } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { vote as voteRoute } from '@/routes/quizzes';
import type { VoteState } from '@/types';

// PRD §9 upvote toggle with the count. Guests may press it: the server sends them to
// Google sign-in and back to this page (PRD §3). Q7: when voting isn't possible (own
// quiz, unlisted), a note says why.
const props = defineProps<{ ulid: string; count: number; vote: VoteState }>();

const page = usePage();
const error = computed(() => page.props.errors?.vote as string | undefined);
const sending = ref(false);

function toggle(): void {
    router.post(
        voteRoute(props.ulid).url,
        {},
        {
            preserveScroll: true,
            onStart: () => (sending.value = true),
            onFinish: () => (sending.value = false),
        },
    );
}
</script>

<template>
    <div class="space-y-1">
        <Button
            :variant="vote.voted ? 'default' : 'outline'"
            size="sm"
            :disabled="!vote.can_toggle || sending"
            :aria-pressed="vote.voted"
            :aria-label="vote.voted ? 'Remove upvote' : 'Upvote'"
            data-test="vote"
            @click="toggle"
        >
            <ThumbsUp class="size-4" />
            <span class="tabular-nums" data-test="upvotes">{{ count }}</span>
        </Button>
        <p
            v-if="error || vote.note"
            class="text-xs text-muted-foreground"
            data-test="vote-note"
            :class="{ 'text-red-600 dark:text-red-400': error }"
        >
            {{ error ?? vote.note }}
        </p>
    </div>
</template>

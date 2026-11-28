<script setup lang="ts">
import { Badge } from '@/components/ui/badge';
import type { QuizStatus } from '@/types';

// Status and, for published quizzes, visibility (PRD §5, §7 "status and visibility").
defineProps<{ status: QuizStatus; listed: boolean }>();

const labels: Record<QuizStatus, string> = {
    draft: 'Draft',
    published: 'Published',
    unpublished: 'Unpublished',
};
</script>

<template>
    <div class="flex flex-wrap items-center gap-1.5">
        <Badge
            :variant="status === 'published' ? 'default' : 'secondary'"
            :data-test="`status-${status}`"
        >
            {{ labels[status] }}
        </Badge>
        <Badge v-if="status === 'published'" variant="outline">
            {{ listed ? 'Listed' : 'Unlisted' }}
        </Badge>
    </div>
</template>

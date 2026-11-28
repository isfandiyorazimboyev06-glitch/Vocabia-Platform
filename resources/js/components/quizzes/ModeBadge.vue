<script setup lang="ts">
import { Badge } from '@/components/ui/badge';
import type { QuizMode } from '@/types';

// PRD §6: a Strict / Casual badge on quiz cards and on the play screen.
defineProps<{ mode: QuizMode }>();
</script>

<template>
    <Badge
        :variant="mode === 'strict' ? 'default' : 'secondary'"
        :data-test="`mode-${mode}`"
    >
        {{ mode === 'strict' ? 'Strict' : 'Casual' }}
    </Badge>
</template>

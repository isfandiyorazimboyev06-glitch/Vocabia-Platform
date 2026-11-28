<script setup lang="ts">
import SignInWithGoogleButton from '@/components/identity/SignInWithGoogleButton.vue';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

// PRD §3 / §7: guests see this card in the sidebar instead of recent plays.
</script>

<template>
    <Card data-test="guest-sign-in-card">
        <CardHeader>
            <CardTitle class="text-base"
                >Sign in to track your progress</CardTitle
            >
        </CardHeader>
        <CardContent>
            <SignInWithGoogleButton />
        </CardContent>
    </Card>
</template>

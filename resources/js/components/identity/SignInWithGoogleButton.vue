<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { redirect as googleRedirect } from '@/routes/auth/google';

// A plain link, not an Inertia <Link>: sign-in is a full-page redirect to Google.
</script>

<template>
    <Button :as-child="true" size="sm">
        <a :href="googleRedirect().url">Sign in with Google</a>
    </Button>
</template>

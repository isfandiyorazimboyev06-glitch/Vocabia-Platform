<script setup lang="ts">
import AppSidebar from '@/components/layout/AppSidebar.vue';
import AppTopBar from '@/components/layout/AppTopBar.vue';
import { Toaster } from '@/components/ui/sonner';

// PRD §7 layout: top bar, then the left sidebar beside the page content.
// On narrow screens the sidebar moves below the content.
</script>

<template>
    <div class="flex min-h-screen flex-col bg-background text-foreground">
        <AppTopBar />
        <div class="flex flex-1 flex-col md:flex-row">
            <main class="min-w-0 flex-1 p-4 md:order-last md:p-6">
                <slot />
            </main>
            <AppSidebar />
        </div>
        <Toaster />
    </div>
</template>

<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { publish } from '@/routes/admin/sites';

const props = defineProps<{ siteSlug: string }>();

const publishing = ref(false);

function publishChanges() {
    router.post(publish(props.siteSlug).url, {}, {
        preserveScroll: true,
        onStart: () => (publishing.value = true),
        onFinish: () => (publishing.value = false),
    });
}
</script>

<template>
    <div role="status" class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-500/40 bg-amber-50 p-4 dark:bg-amber-950/30">
        <p class="text-sm">
            <strong class="font-semibold">Tenés cambios sin publicar.</strong>
            Tus clientes siguen viendo la versión anterior hasta que publiques.
        </p>
        <Button class="h-11" :disabled="publishing" @click="publishChanges"><Spinner v-if="publishing" />Publicar cambios</Button>
    </div>
</template>

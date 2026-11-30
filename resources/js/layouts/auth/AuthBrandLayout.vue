<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import home from '@/actions/App/Http/Controllers/HomeController';
import AppLogoIcon from '@/components/AppLogoIcon.vue';

defineProps<{
    title?: string;
    description?: string;
}>();

const page = usePage();
const name = computed(() => page.props.name);
const photos = computed(() => page.props.authArt ?? []);
</script>

<template>
    <main
        class="grid min-h-svh bg-background text-foreground lg:grid-cols-[1.1fr_1fr]"
    >
        <!-- Photos of the shops: a strip on top on a phone, a 2 × 2 wall on the left on a computer. -->
        <div
            aria-hidden="true"
            class="auth-art grid h-36 auto-cols-fr grid-flow-col grid-rows-1 gap-1.5 p-1.5 sm:h-48 lg:sticky lg:top-0 lg:h-svh lg:grid-flow-row lg:grid-cols-2 lg:grid-rows-2"
        >
            <template v-if="photos.length">
                <img
                    v-for="(photo, i) in photos"
                    :key="photo.src"
                    :src="photo.src"
                    alt=""
                    :loading="i < 2 ? 'eager' : 'lazy'"
                    decoding="async"
                    :style="{
                        objectPosition: photo.position,
                        animationDelay: `${i * 70}ms`,
                    }"
                    :class="[
                        'size-full rounded-2xl object-cover lg:rounded-3xl',
                        photos.length === 1 && 'lg:col-span-2 lg:row-span-2',
                        photos.length === 2 && 'lg:row-span-2',
                        photos.length === 3 && i === 0 && 'lg:row-span-2',
                    ]"
                />
            </template>
            <div
                v-else
                class="grid size-full place-items-center rounded-2xl bg-muted lg:col-span-2 lg:row-span-2 lg:rounded-3xl"
            >
                <AppLogoIcon
                    class="size-16 text-muted-foreground/40 lg:size-40"
                />
            </div>
        </div>

        <div
            class="flex items-start justify-center px-4 pt-8 pb-12 sm:items-center sm:py-12 lg:px-16"
        >
            <div
                class="auth-card grid w-full max-w-[420px] gap-7 [&_[data-slot=button]]:h-12 [&_[data-slot=button]]:rounded-full [&_[data-slot=button]]:text-base [&_[data-slot=input]]:h-12 [&_[data-slot=input]]:rounded-xl [&_[data-slot=input]]:text-base"
            >
                <Link
                    :href="home()"
                    class="flex w-fit items-center gap-3 rounded-lg"
                >
                    <AppLogoIcon class="size-10 text-foreground" />
                    <span class="text-lg font-semibold tracking-tight">{{
                        name
                    }}</span>
                </Link>

                <header class="grid gap-2">
                    <h1
                        class="text-3xl font-semibold tracking-tight text-balance sm:text-4xl"
                    >
                        {{ title }}
                    </h1>
                    <p
                        v-if="description"
                        class="text-base text-muted-foreground"
                    >
                        {{ description }}
                    </p>
                </header>

                <slot />
            </div>
        </div>
    </main>
</template>

<style scoped>
.auth-art img,
.auth-card {
    animation: auth-in 400ms cubic-bezier(0.2, 0.7, 0.2, 1) both;
}

@keyframes auth-in {
    from {
        opacity: 0;
        transform: translateY(8px);
    }
}

@media (prefers-reduced-motion: reduce) {
    .auth-art img,
    .auth-card {
        animation: none;
    }
}
</style>

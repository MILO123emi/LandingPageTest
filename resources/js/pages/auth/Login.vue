<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { authRoutes, formFor } from '@/lib/authRoutes';

const routes = authRoutes();

defineOptions({
    layout: {
        title: 'Entrá al panel',
        description: 'Usá el correo y la contraseña de tu cuenta.',
    },
});

defineProps<{
    status?: string;
}>();
</script>

<template>
    <Head title="Entrar" />

    <p
        v-if="status"
        role="status"
        class="rounded-xl bg-green-50 px-4 py-3 text-sm font-medium text-green-800 dark:bg-green-950 dark:text-green-200"
    >
        {{ status }}
    </p>

    <Form
        v-bind="formFor(routes.loginStore)"
        :reset-on-success="['password']"
        v-slot="{ errors, processing }"
        class="grid gap-6"
    >
        <div class="grid gap-2">
            <Label for="email">Correo</Label>
            <Input
                id="email"
                type="email"
                name="email"
                required
                v-focus
                autocomplete="username"
                inputmode="email"
                placeholder="nombre@gmail.com"
                :aria-invalid="errors.email ? 'true' : undefined"
                aria-describedby="email-error"
            />
            <InputError id="email-error" :message="errors.email" />
        </div>

        <div class="grid gap-2">
            <Label for="password">Contraseña</Label>
            <PasswordInput
                id="password"
                name="password"
                required
                autocomplete="current-password"
                :aria-invalid="errors.password ? 'true' : undefined"
                aria-describedby="password-error"
            />
            <InputError id="password-error" :message="errors.password" />
        </div>

        <Label
            for="remember"
            class="flex min-h-11 items-center gap-3 font-normal"
        >
            <Checkbox
                id="remember"
                name="remember"
                :default-value="true"
                class="size-5"
            />
            <span>Mantener la sesión abierta en este aparato</span>
        </Label>

        <Button
            type="submit"
            class="w-full"
            :disabled="processing"
            :aria-busy="processing"
            data-test="login-button"
        >
            <Spinner v-if="processing" />
            {{ processing ? 'Entrando…' : 'Entrar' }}
        </Button>

        <TextLink
            :href="routes.recoveryCreate"
            class="justify-self-center py-2"
        >
            ¿Olvidaste tu contraseña?
        </TextLink>
    </Form>
</template>

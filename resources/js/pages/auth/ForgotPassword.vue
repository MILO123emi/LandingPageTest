<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { authRoutes, formFor } from '@/lib/authRoutes';

const routes = authRoutes();

defineOptions({
    layout: {
        title: '¿Olvidaste tu contraseña?',
        description: 'Escribí tu correo y te mandamos un código de 6 dígitos.',
    },
});
</script>

<template>
    <Head title="¿Olvidaste tu contraseña?" />
    <Form
        v-bind="formFor(routes.recoveryStore)"
        class="grid gap-6"
        v-slot="{ errors, processing }"
    >
        <div class="grid gap-2">
            <Label for="email">Correo</Label>
            <Input
                id="email"
                name="email"
                type="email"
                autocomplete="username"
                inputmode="email"
                placeholder="nombre@gmail.com"
                required
                v-focus
                :aria-invalid="errors.email ? 'true' : undefined"
                aria-describedby="email-error"
            />
            <InputError id="email-error" :message="errors.email" />
        </div>
        <Button
            type="submit"
            class="w-full"
            :disabled="processing"
            :aria-busy="processing"
        >
            <Spinner v-if="processing" />{{
                processing ? 'Enviando…' : 'Mandarme el código'
            }}
        </Button>
        <TextLink :href="routes.login" class="justify-self-center py-2"
            >Volver a entrar</TextLink
        >
    </Form>
</template>

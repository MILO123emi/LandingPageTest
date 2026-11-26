<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { authRoutes, formFor } from '@/lib/authRoutes';

const routes = authRoutes();

defineOptions({
    layout: {
        title: 'Confirmá tu contraseña',
        description: 'Por seguridad, escribí tu contraseña para seguir.',
    },
});
</script>

<template>
    <Head title="Confirmá tu contraseña" />

    <Form
        v-bind="formFor(routes.confirmStore)"
        reset-on-success
        class="grid gap-6"
        v-slot="{ errors, processing }"
    >
        <div class="grid gap-2">
            <Label for="password">Contraseña</Label>
            <PasswordInput
                id="password"
                name="password"
                required
                autocomplete="current-password"
                autofocus
                :aria-invalid="errors.password ? 'true' : undefined"
                aria-describedby="password-error"
            />
            <InputError id="password-error" :message="errors.password" />
        </div>

        <Button
            type="submit"
            class="w-full"
            :disabled="processing"
            :aria-busy="processing"
            data-test="confirm-password-button"
        >
            <Spinner v-if="processing" />{{
                processing ? 'Confirmando…' : 'Confirmar'
            }}
        </Button>
    </Form>
</template>

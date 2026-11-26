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
        description:
            'Por seguridad, escribí tu contraseña para seguir.',
    },
});
</script>

<template>
    <Head title="Confirmá tu contraseña" />

    <Form
        v-bind="formFor(routes.confirmStore)"
        reset-on-success
        v-slot="{ errors, processing }"
    >
        <div class="space-y-6">
            <div class="grid gap-2">
                <Label htmlFor="password">Contraseña</Label>
                <PasswordInput
                    id="password"
                    name="password"
                    class="mt-1 block w-full"
                    required
                    autocomplete="current-password"
                    autofocus
                />

                <InputError :message="errors.password" />
            </div>

            <div class="flex items-center">
                <Button
                    class="w-full"
                    :disabled="processing"
                    data-test="confirm-password-button"
                >
                    <Spinner v-if="processing" />
                    Confirmar
                </Button>
            </div>
        </div>
    </Form>
</template>

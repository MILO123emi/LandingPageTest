<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import ForcedPasswordController from '@/actions/App/Http/Controllers/Settings/ForcedPasswordController';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { authRoutes, linkFor } from '@/lib/authRoutes';

const routes = authRoutes();

defineOptions({
    layout: {
        title: 'Cambiá tu contraseña',
        description:
            'Es tu primera vez en el panel. Elegí una contraseña nueva de al menos 10 caracteres.',
    },
});

defineProps<{ passwordRules: string }>();
</script>

<template>
    <Head title="Cambiá tu contraseña" />
    <Form
        v-bind="ForcedPasswordController.update.form()"
        class="grid gap-6"
        v-slot="{ errors, processing }"
    >
        <div class="grid gap-2">
            <Label for="password">Contraseña nueva</Label>
            <PasswordInput
                id="password"
                name="password"
                autocomplete="new-password"
                :passwordrules="passwordRules"
                required
                v-focus
                :aria-invalid="errors.password ? 'true' : undefined"
                aria-describedby="password-error"
            />
            <InputError id="password-error" :message="errors.password" />
        </div>
        <div class="grid gap-2">
            <Label for="password_confirmation">Repetí la contraseña</Label>
            <PasswordInput
                id="password_confirmation"
                name="password_confirmation"
                autocomplete="new-password"
                :passwordrules="passwordRules"
                required
                :aria-invalid="
                    errors.password_confirmation ? 'true' : undefined
                "
                aria-describedby="password_confirmation-error"
            />
            <InputError
                id="password_confirmation-error"
                :message="errors.password_confirmation"
            />
        </div>
        <Button
            type="submit"
            class="w-full"
            :disabled="processing"
            :aria-busy="processing"
        >
            <Spinner v-if="processing" />{{
                processing ? 'Guardando…' : 'Guardar y entrar'
            }}
        </Button>
    </Form>
    <TextLink
        :href="linkFor(routes.logout, 'post')"
        method="post"
        as="button"
        class="justify-self-center py-2"
        >Salir</TextLink
    >
</template>

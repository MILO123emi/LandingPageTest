<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { REGEXP_ONLY_DIGITS } from 'vue-input-otp';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { authRoutes, formFor } from '@/lib/authRoutes';

const routes = authRoutes();

defineProps<{ email: string }>();
defineOptions({ layout: { title: 'Te mandamos un código' } });
</script>

<template>
    <Head title="Escribí el código" />
    <p role="status" class="text-base text-muted-foreground">
        Si {{ email }} tiene cuenta, te llegó un correo con un código. Vence en
        10 minutos.
    </p>
    <Form
        v-bind="formFor(routes.recoveryUpdate, 'put')"
        class="grid gap-6"
        :reset-on-success="['password', 'password_confirmation', 'code']"
        v-slot="{ errors, processing }"
    >
        <div class="grid gap-2">
            <Label for="code">Código</Label>
            <InputOTP
                id="code"
                name="code"
                :maxlength="6"
                inputmode="numeric"
                autocomplete="one-time-code"
                autofocus
                :pattern="REGEXP_ONLY_DIGITS"
                aria-describedby="code-error"
            >
                <InputOTPGroup
                    ><InputOTPSlot
                        v-for="index in 6"
                        :key="index"
                        :index="index - 1"
                        class="size-12 text-lg"
                /></InputOTPGroup>
            </InputOTP>
            <InputError id="code-error" :message="errors.code" />
        </div>
        <div class="grid gap-2">
            <Label for="password">Contraseña nueva</Label>
            <PasswordInput
                id="password"
                name="password"
                autocomplete="new-password"
                required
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
                processing ? 'Guardando…' : 'Cambiar contraseña'
            }}
        </Button>
        <TextLink :href="routes.recoveryCreate" class="justify-self-center py-2"
            >Pedir otro código</TextLink
        >
    </Form>
</template>

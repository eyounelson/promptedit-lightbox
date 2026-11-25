<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/password/confirm';

defineOptions({
    layout: {
        title: 'Confirm your password',
        description: 'Enter your password again before continuing.',
    },
});
</script>

<template>
    <Form
        v-bind="store.form()"
        reset-on-success
        v-slot="{ errors, processing }"
        class="flex flex-col gap-8"
    >
        <Head title="Confirm password" />

        <div class="flex flex-col gap-2">
            <Label for="password">Password</Label>
            <PasswordInput
                id="password"
                name="password"
                required
                autocomplete="current-password"
                autofocus
                :aria-invalid="Boolean(errors.password)"
            />
            <InputError :message="errors.password" />
        </div>

        <Button
            type="submit"
            class="w-full"
            :disabled="processing"
            :aria-busy="processing"
            data-test="confirm-password-button"
        >
            <Spinner v-if="processing" />
            Confirm password
        </Button>
    </Form>
</template>

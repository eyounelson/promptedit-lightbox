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
import { register } from '@/routes';
import { store } from '@/routes/login';

defineOptions({
    layout: {
        title: 'Sign in to Lightbox',
    },
});
</script>

<template>
    <Form
        v-bind="store.form()"
        :reset-on-success="['password']"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-8"
    >
        <Head title="Sign in" />

        <div class="flex flex-col gap-6">
            <div class="flex flex-col gap-2">
                <Label for="email">Email</Label>
                <Input
                    id="email"
                    type="email"
                    name="email"
                    required
                    v-focus
                    autocomplete="email"
                    placeholder="you@example.com"
                    :aria-invalid="Boolean(errors.email)"
                />
                <InputError :message="errors.email" />
            </div>

            <div class="flex flex-col gap-2">
                <Label for="password">Password</Label>
                <PasswordInput
                    id="password"
                    name="password"
                    required
                    autocomplete="current-password"
                    :aria-invalid="Boolean(errors.password)"
                />
                <InputError :message="errors.password" />
            </div>

            <Label for="remember" class="gap-3">
                <Checkbox id="remember" name="remember" />
                Keep me signed in
            </Label>
        </div>

        <Button
            type="submit"
            class="w-full"
            :disabled="processing"
            :aria-busy="processing"
            data-test="login-button"
        >
            <Spinner v-if="processing" />
            Sign in
        </Button>

        <p class="text-muted">
            New to Lightbox?
            <TextLink :href="register()">Create an account</TextLink>
        </p>
    </Form>
</template>

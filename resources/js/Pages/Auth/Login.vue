<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import AuthCard from '@/components/auth/AuthCard.vue';
import { MESSAGES } from '@/constants/messages';

const props = defineProps<{
    status?: string | null;
    // 手元(APP_ENV=local)で試すときだけ渡される開発用アカウント
    demoAccounts?: { label: string; email: string; password: string }[];
}>();

const form = useForm({
    email: props.demoAccounts?.[0]?.email ?? '',
    password: props.demoAccounts?.[0]?.password ?? '',
    remember: false,
});

const fill = (account: { email: string; password: string }): void => {
    form.email = account.email;
    form.password = account.password;
};

const submit = (): void => {
    form.post('/login', {
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <AuthCard :title="MESSAGES.customerUi.auth.login.title" :subtitle="MESSAGES.customerUi.auth.login.subtitle">
        <v-alert v-if="status" type="success" variant="tonal" density="comfortable" class="mb-4">
            {{ status }}
        </v-alert>

        <div v-if="(demoAccounts?.length ?? 0) > 1" class="d-flex align-center ga-2 mb-3">
            <span class="text-body-2 text-medium-emphasis">開発用アカウント:</span>
            <v-btn v-for="account in demoAccounts" :key="account.email" size="small" variant="tonal" @click="fill(account)">
                {{ account.label }}
            </v-btn>
        </div>

        <v-form @submit.prevent="submit">
            <v-text-field
                v-model="form.email"
                :label="MESSAGES.customerUi.auth.email"
                type="email"
                autocomplete="email"
                :error-messages="form.errors.email"
                autofocus
                required
            />
            <v-text-field
                v-model="form.password"
                :label="MESSAGES.customerUi.auth.password"
                type="password"
                autocomplete="current-password"
                :error-messages="form.errors.password"
                required
            />
            <div class="d-flex align-center justify-space-between mb-2">
                <v-checkbox
                    v-model="form.remember"
                    :label="MESSAGES.customerUi.auth.login.remember"
                    density="compact"
                    hide-details
                />
                <a href="/forgot-password" class="text-body-2">{{ MESSAGES.customerUi.auth.login.forgot }}</a>
            </div>
            <v-btn
                type="submit"
                color="primary"
                variant="flat"
                size="large"
                block
                :loading="form.processing"
            >
                {{ MESSAGES.customerUi.auth.login.title }}
            </v-btn>
        </v-form>

        <div class="app-auth-divider my-5" role="separator" :aria-label="MESSAGES.customerUi.auth.or">
            <span>{{ MESSAGES.customerUi.auth.or }}</span>
        </div>

        <v-btn
            :href="'/auth/google/redirect'"
            variant="outlined"
            size="large"
            block
            class="app-google-btn"
        >
            <span class="app-google-btn__icon" aria-hidden="true">
                <svg viewBox="0 0 18 18" width="18" height="18">
                    <path fill="#4285F4" d="M17.64 9.2c0-.64-.06-1.25-.16-1.84H9v3.48h4.84a4.14 4.14 0 0 1-1.8 2.72v2.26h2.92c1.7-1.57 2.68-3.88 2.68-6.62z" />
                    <path fill="#34A853" d="M9 18c2.43 0 4.47-.8 5.96-2.18l-2.92-2.26c-.8.54-1.84.86-3.04.86-2.34 0-4.32-1.58-5.03-3.7H.96v2.33A9 9 0 0 0 9 18z" />
                    <path fill="#FBBC05" d="M3.97 10.72A5.4 5.4 0 0 1 3.68 9c0-.6.1-1.18.29-1.72V4.95H.96A9 9 0 0 0 0 9c0 1.45.35 2.82.96 4.05l3.01-2.33z" />
                    <path fill="#EA4335" d="M9 3.58c1.32 0 2.5.45 3.44 1.35l2.58-2.58C13.46.89 11.43 0 9 0A9 9 0 0 0 .96 4.95l3.01 2.33C4.68 5.16 6.66 3.58 9 3.58z" />
                </svg>
            </span>
            {{ MESSAGES.customerUi.auth.login.google }}
        </v-btn>

        <template #footer>
            <span class="text-body-2 text-medium-emphasis">{{ MESSAGES.customerUi.auth.login.noAccount }}</span>
            <a href="/register" class="text-body-2 font-weight-medium ml-1">{{ MESSAGES.customerUi.auth.register.title }}</a>
        </template>
    </AuthCard>
</template>

<script setup lang="ts">
import AppMark from '@/components/common/AppMark.vue';
import { Head, usePage } from '@inertiajs/vue3';

defineProps<{
    title: string;
    subtitle?: string;
}>();

const page = usePage();
const appName = (page.props.name as string) ?? 'サンプル整体院';
</script>

<template>
    <v-app>
        <Head :title="title" />
        <v-main class="app-auth">
            <div class="app-auth__inner">
                <div class="app-auth__brand">
                    <span class="app-auth__mark" aria-hidden="true">
                        <AppMark :size="36" />
                    </span>
                    <span class="app-auth__name">{{ appName }}</span>
                </div>

                <v-card class="app-auth__card" rounded="lg">
                    <v-card-item>
                        <v-card-title class="app-auth__title">{{ title }}</v-card-title>
                        <v-card-subtitle v-if="subtitle" class="app-auth__subtitle">
                            {{ subtitle }}
                        </v-card-subtitle>
                    </v-card-item>
                    <v-card-text>
                        <slot />
                    </v-card-text>
                    <v-card-actions v-if="$slots.footer" class="app-auth__footer">
                        <slot name="footer" />
                    </v-card-actions>
                </v-card>

                <p class="app-auth__legal">
                    © {{ new Date().getFullYear() }} {{ appName }}
                </p>
            </div>
        </v-main>
    </v-app>
</template>

<style scoped>
.app-auth {
    display: flex;
    align-items: center;
    justify-content: center;
    min-height: 100vh;
    background: rgb(var(--v-theme-background));
    padding: var(--app-space-4);
}

.app-auth__inner {
    width: 100%;
    max-width: 25rem;
}

.app-auth__brand {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: var(--app-space-3);
    margin-bottom: var(--app-space-5);
}

.app-auth__name {
    font-size: 1.125rem;
    font-weight: 700;
    letter-spacing: 0.02em;
    color: rgb(var(--v-theme-primary));
}

.app-auth__card {
    border: 1px solid #d9dee5;
    box-shadow: var(--app-shadow-2);
}

.app-auth__title {
    font-size: 1.25rem;
    font-weight: 700;
}

.app-auth__subtitle {
    white-space: normal;
    line-height: 1.6;
    opacity: 0.8;
}

.app-auth__footer {
    justify-content: center;
    padding-block: var(--app-space-4);
}

.app-auth__legal {
    margin-top: var(--app-space-5);
    text-align: center;
    font-size: 0.75rem;
    color: rgb(var(--v-theme-secondary));
}

:deep(.app-auth-divider) {
    display: flex;
    align-items: center;
    gap: var(--app-space-3);
    color: rgb(var(--v-theme-secondary));
    font-size: 0.8125rem;
}

:deep(.app-auth-divider)::before,
:deep(.app-auth-divider)::after {
    content: '';
    flex: 1;
    height: 1px;
    background: #d9dee5;
}

:deep(.app-google-btn) {
    border-color: #d9dee5;
    text-transform: none;
    font-weight: 600;
    letter-spacing: 0;
}

:deep(.app-google-btn__icon) {
    display: inline-flex;
    margin-right: var(--app-space-2);
}
</style>

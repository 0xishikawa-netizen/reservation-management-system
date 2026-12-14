<script setup lang="ts">
import AppMark from '@/components/common/AppMark.vue';
import { Head } from '@inertiajs/vue3';
import { MESSAGES } from '@/constants/messages';

defineProps<{
    appName: string;
}>();
</script>

<template>
    <v-app>
        <Head :title="appName" />

        <v-main class="welcome">
            <div class="welcome__inner">
                <span class="welcome__mark" aria-hidden="true">
                    <AppMark :size="44" />
                </span>

                <h1 class="welcome__title">{{ appName }}</h1>
                <p class="welcome__lead">
                    {{ MESSAGES.customerUi.welcome.leadFirst }}<br />
                    {{ MESSAGES.customerUi.welcome.leadSecond }}
                </p>

                <div class="welcome__actions">
                    <v-btn color="primary" variant="flat" size="large" href="/login">
                        {{ MESSAGES.customerUi.welcome.login }}
                    </v-btn>
                    <v-btn color="primary" variant="outlined" size="large" href="/register">
                        {{ MESSAGES.customerUi.welcome.register }}
                    </v-btn>
                </div>
            </div>
        </v-main>
    </v-app>
</template>

<style scoped>
.welcome {
    display: flex;
    align-items: center;
    justify-content: center;
    min-height: 100vh;
    background: rgb(var(--v-theme-background));
    padding: var(--app-space-5);
}

.welcome__inner {
    width: min(100%, 30rem);
    text-align: center;
}

.welcome__mark {
    display: inline-flex;
    margin-bottom: var(--app-space-4);
}

.welcome__title {
    font-size: 1.5rem;
    font-weight: 700;
    letter-spacing: 0.02em;
    color: rgb(var(--v-theme-primary));
    margin: 0 0 var(--app-space-3);
}

.welcome__lead {
    line-height: 1.8;
    color: rgb(var(--v-theme-on-background));
    opacity: 0.75;
    margin: 0 0 var(--app-space-6);
}

.welcome__actions {
    display: flex;
    gap: var(--app-space-3);
    justify-content: center;
    flex-wrap: wrap;
}
</style>

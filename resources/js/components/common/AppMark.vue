<script setup lang="ts">
// 特定の店舗を連想させない、汎用のカレンダー形の印。public/favicon.svg と同じ図形にする。
withDefaults(defineProps<{ size?: number }>(), { size: 36 });
</script>

<template>
    <svg viewBox="0 0 40 40" :width="size" :height="size" aria-hidden="true">
        <rect x="3" y="6" width="34" height="31" rx="7" fill="rgb(var(--v-theme-primary))" />
        <rect x="11" y="2" width="4" height="9" rx="2" fill="#0087C5" />
        <rect x="25" y="2" width="4" height="9" rx="2" fill="#0087C5" />
        <path d="M12 23.5 L18 29 L28.5 18" fill="none" stroke="#fff" stroke-width="4" stroke-linecap="round" stroke-linejoin="round" />
    </svg>
</template>

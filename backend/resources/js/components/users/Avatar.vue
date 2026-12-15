<script setup>
defineProps({ name: String });
</script>

<template>
    <span aria-hidden="true" class="grid size-10 shrink-0 place-items-center rounded-full bg-teal-100 text-sm font-bold text-teal-900">
        {{ name.trim().split(/\s+/).slice(0, 2).map(word => word[0]).join('').toUpperCase() }}
    </span>
</template>

<template>
    <main class="relative isolate grid min-h-dvh place-items-center overflow-hidden bg-[#091c33] px-5 py-12 text-[#091c33]">
        <svg class="absolute inset-0 -z-10 size-full" viewBox="0 0 1440 900" preserveAspectRatio="xMidYMid slice" aria-hidden="true">
            <g fill="none" stroke="#65ebd1" stroke-opacity=".14">
                <path v-for="i in 16" :key="i" :transform="'translate(0 ' + i * 17 + ')'"
                    d="M-80 280 C310 -210 330 860 940 440 S1390 340 1580 200"/>
            </g>
        </svg>
        <div class="w-full max-w-md">
            <div class="mb-8 flex items-center justify-center gap-2 text-white">
                <img src="/favicon.svg" alt="" class="size-10">
                <span class="text-2xl font-bold tracking-tight">ReadMyPact</span>
                <span class="ml-2 border-l border-slate-600 pl-4 text-sm text-teal-200">Admin</span>
            </div>
            <slot />
        </div>
    </main>
</template>

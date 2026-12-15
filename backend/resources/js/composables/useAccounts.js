import { ref, toValue, watch } from 'vue';

export function useAccounts(url) {
    const data = ref(null);
    const failed = ref(false);
    const attempt = ref(0);

    watch([() => toValue(url), attempt], async ([path], previous, onCleanup) => {
        const controller = new AbortController();
        onCleanup(() => controller.abort());
        data.value = null;
        failed.value = false;
        try {
            const response = await fetch(path, {
                headers: { Accept: 'application/json' },
                signal: controller.signal,
                cache: 'no-store',
            });
            if (response.status === 401) {
                window.location.assign('/login');
                return;
            }
            if (!response.ok) throw new Error('Request failed');
            data.value = await response.json();
        } catch {
            if (!controller.signal.aborted) failed.value = true;
        }
    }, { immediate: true });

    return { data, failed, retry: () => attempt.value++ };
}

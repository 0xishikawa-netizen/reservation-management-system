import { onBeforeUnmount, onMounted, ref, type Ref } from 'vue';

/**
 * 管理画面のセッション維持。
 *
 * 管理画面では無操作の時間が続いても自動でログアウトしない。
 * 施術・接客・会計の間に Laravel のセッションが期限切れにならないよう、
 * 画面を開いている間はサーバーに定期的にリクエストを送る。
 *
 * アカウントの無効化や明示的なログアウトなどでサーバーが 401 または 419 を返した場合だけ、
 * sessionLost を設定して確認を終了する。失効後の再試行を繰り返さないため。
 */
export const KEEP_ALIVE_INTERVAL_MS = 10 * 60 * 1000;
/** タブ復帰時の確認を連打しないための最短間隔。 */
export const KEEP_ALIVE_MIN_GAP_MS = 60 * 1000;

export function useSessionKeepAlive(url = '/admin/session/keep-alive'): { sessionLost: Ref<boolean>; ping: () => Promise<void> } {
    const sessionLost = ref(false);
    let timer: ReturnType<typeof setInterval> | null = null;
    let lastPing = 0;

    const stop = (): void => {
        if (timer !== null) clearInterval(timer);
        timer = null;
        document.removeEventListener('visibilitychange', onVisible);
        window.removeEventListener('focus', onVisible);
    };

    const ping = async (): Promise<void> => {
        if (sessionLost.value) return;
        lastPing = Date.now();
        try {
            const response = await fetch(url, {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            const toLogin = response.redirected && new URL(response.url, window.location.origin).pathname === '/login';
            if (response.status === 401 || response.status === 419 || toLogin) {
                sessionLost.value = true;
                stop();
            }
        } catch {
            // 通信断はログアウト扱いにしない。次の定期確認で再度試す。
        }
    };

    function onVisible(): void {
        if (document.visibilityState === 'visible' && Date.now() - lastPing >= KEEP_ALIVE_MIN_GAP_MS) void ping();
    }

    onMounted(() => {
        lastPing = Date.now();
        timer = setInterval(() => void ping(), KEEP_ALIVE_INTERVAL_MS);
        document.addEventListener('visibilitychange', onVisible);
        window.addEventListener('focus', onVisible);
    });

    onBeforeUnmount(stop);

    return { sessionLost, ping };
}

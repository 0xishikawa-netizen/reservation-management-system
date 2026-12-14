/**
 * 予約台帳の左パネル内で「戻る」を使えるよう、直前の表示状態を数件だけスタックに保持する。
 * ブラウザーの履歴は増やさない。
 * Vue コンポーネントから独立させているのは、Vitest でそのままユニットテストできるようにするため。
 */

export function pushPanelHistoryStack<T>(stack: T[], entry: T, limit: number): T[] {
    return [...stack, entry].slice(-limit);
}

export interface PopResult<T> {
    target: T | null;
    rest: T[];
}

export function popPanelHistoryStack<T>(stack: T[]): PopResult<T> {
    if (stack.length === 0) {
        return { target: null, rest: stack };
    }

    return { target: stack[stack.length - 1], rest: stack.slice(0, -1) };
}

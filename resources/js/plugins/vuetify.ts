import 'vuetify/styles';
import { createVuetify } from 'vuetify';
import { ja } from 'vuetify/locale';

/**
 * 全画面で使う色を Vuetify のテーマで管理する。
 *
 * 主要な操作とリンクには紺色（#1A2653）を使う。
 *
 * - 状態を表す色は紺色と区別し、成功・警告・エラー・情報で使い分ける。
 *     業務上の状態と色名の対応は design/tokens.ts の statusColor で定義する。
 * - Web フォントに依存せず、淡い影、枠線、背景色の差で画面の階層を表す。
 */
const app = {
    dark: false,
    colors: {
        // ── 基本色
        primary: '#1A2653', // 主要なボタンとリンク
        'primary-darken-1': '#12193C', // アプリバー、ホバー時、押下時、ナビゲーションの選択状態
        secondary: '#5B6470', // 補助的な操作
        accent: '#0087C5', // アクセントカラー

        // ── 面
        background: '#F5F6F8', // 白いカードとの境界が見えるように淡い灰色にする。
        surface: '#FFFFFF',
        'surface-bright': '#FFFFFF',
        'surface-light': '#F1F3F7', // 入れ子パネル
        'surface-variant': '#5B6470',
        'on-surface-variant': '#F1F3F7',
        'brand-soft': '#EBEFF6', // 選択行などの薄い背景色

        // ── テキスト
        'on-background': '#1F2430',
        'on-surface': '#1F2430',

        // ── 状態別の色は紺色と区別し、白地でのコントラスト比 4.5:1 以上を目安にする。
        success: '#1F7A4D',
        warning: '#A85F00', // 白地でコントラスト比 4.5:1 を満たすように調整
        error: '#C0261C',
        info: '#0A6FA6',
    },
    variables: {
        'border-color': '#D9DEE5',
        'border-opacity': 1,
        'high-emphasis-opacity': 0.92,
        'medium-emphasis-opacity': 0.66,
        'theme-surface-light': '#F1F3F7',
    },
} as const;

export default createVuetify({
    // Vuetify 標準 UI 文言（「Items per page:」等）を日本語化する。
    locale: {
        locale: 'ja',
        fallback: 'en',
        messages: { ja },
    },
    theme: {
        defaultTheme: 'app',
        themes: { app },
    },
    defaults: {
        // 画面で個別に指定した variant を優先し、未指定の場合は共通の既定値を使う。
        global: {
            // ドロップシャドウを弱め、面と枠線で階層を出す。
            elevation: 0,
        },
        VCard: {
            rounded: 'lg',
            border: true,
            flat: true,
        },
        VBtn: {
            rounded: 'md',
            // 全大文字をやめて視認性を上げる（日本語 UI）。
            class: 'text-none',
        },
        VChip: {
            rounded: 'sm',
        },
        // 入力欄は全画面で同じ見た目（枠線あり・標準の高さ）にそろえる。個別に変えるのは例外の画面だけ。
        VTextField: {
            color: 'primary',
            variant: 'outlined',
            density: 'comfortable',
        },
        // 選択欄にブラウザの入力履歴（過去に入力した日付など）の候補が重なって出ないようにする。
        VSelect: {
            color: 'primary',
            autocomplete: 'off',
            variant: 'outlined',
            density: 'comfortable',
        },
        VAutocomplete: {
            color: 'primary',
            autocomplete: 'off',
            variant: 'outlined',
            density: 'comfortable',
        },
        VCombobox: {
            color: 'primary',
            autocomplete: 'off',
            variant: 'outlined',
            density: 'comfortable',
        },
        VTextarea: {
            color: 'primary',
            variant: 'outlined',
            density: 'comfortable',
        },
        // チェック・ラジオ・スイッチ・切り替えボタンも全画面で同じ色・大きさにそろえる。
        VCheckbox: {
            color: 'primary',
            density: 'compact',
        },
        VRadioGroup: {
            color: 'primary',
            density: 'compact',
        },
        VRadio: {
            color: 'primary',
            density: 'compact',
        },
        VSwitch: {
            color: 'primary',
            density: 'compact',
            inset: false,
        },
        VBtnToggle: {
            color: 'primary',
            variant: 'outlined',
            density: 'comfortable',
            divided: true,
        },
        VAlert: {
            rounded: 'md',
            border: 'start',
        },
        VAppBar: {
            flat: true,
        },
    },
});

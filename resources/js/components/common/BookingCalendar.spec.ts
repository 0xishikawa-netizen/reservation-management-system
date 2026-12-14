import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import BookingCalendar from './BookingCalendar.vue';

describe('BookingCalendar', () => {
    it('当日へ移動するボタンを「今日」と表示する', () => {
        const calendar = mount(BookingCalendar, { props: { modelValue: '2026-09-15' } });
        expect(calendar.get('.app-cal__today').text()).toBe('今日');
    });
});

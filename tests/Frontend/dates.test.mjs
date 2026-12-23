import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    formatDateDisplay,
    formatDateTimeDisplay,
    formatAuditDates,
    parseDateInput,
} from '../../resources/js/lib/dates.ts';

test('dates use exact dd.mm.yyyy without a trailing dot or timezone shift', () => {
    for (const value of [
        '2026-12-09',
        '2026-12-09T23:30:00Z',
        '09.12.2026',
        '09.12.2026.',
    ]) {
        assert.equal(formatDateDisplay(value), '09.12.2026');
    }
    assert.equal(formatDateDisplay(null), '-');
    assert.equal(formatDateDisplay(''), '-');
});

test('date entry accepts calendar dates and rejects impossible or incomplete input', () => {
    assert.equal(parseDateInput('09.12.2026'), '2026-12-09');
    assert.equal(parseDateInput('29.02.2028'), '2028-02-29');
    assert.equal(parseDateInput(''), '');
    for (const value of [
        '29.02.2027',
        '31.04.2026',
        '00.12.2026',
        '09.13.2026',
        '09.12.',
        '2026-12-09',
        '09.12.0000',
    ]) {
        assert.equal(parseDateInput(value), null);
    }
});

test('timestamp displays preserve existing local dates and use Sarajevo for ISO timestamps', () => {
    assert.equal(
        formatDateTimeDisplay('2026-12-22T23:30:00Z'),
        '23.12.2026 00:30',
    );
    assert.equal(formatDateTimeDisplay('06.04.2026 13:20'), '06.04.2026 13:20');
    assert.equal(
        formatDateTimeDisplay('06.04.2026. 13:20'),
        '06.04.2026 13:20',
    );
});

test('audit date formatting handles nested values without changing the original data', () => {
    const source = {
        datum_polaska: '2026-12-09',
        rate: [{ datum_predracuna: '2026-12-01' }],
        note: 'Trip 2026-12-09',
        total: 250,
    };
    assert.deepEqual(formatAuditDates(source), {
        datum_polaska: '09.12.2026',
        rate: [{ datum_predracuna: '01.12.2026' }],
        note: 'Trip 2026-12-09',
        total: 250,
    });
    assert.equal(source.datum_polaska, '2026-12-09');
});

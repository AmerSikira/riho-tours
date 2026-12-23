import assert from 'node:assert/strict';
import { test } from 'node:test';
import { agencyDate, paymentDeadlines } from '../../resources/js/lib/payment-deadlines.ts';

test('installment deadlines use the displayed issue date and arrangement departure', () => {
    assert.deepEqual(paymentDeadlines('02.12.2026', {
        datum_polaska: '2026-12-30', proforma_payment_days: 7, full_payment_days_before_departure: 7,
    }), { dueDate: '09.12.2026', fullPaymentDueDate: '23.12.2026' });
});

test('optional terms remain independent', () => {
    assert.deepEqual(paymentDeadlines('23.12.2026', { datum_polaska: null }), {
        dueDate: null, fullPaymentDueDate: null,
    });
    assert.deepEqual(paymentDeadlines('23.12.2026', {
        datum_polaska: null, proforma_payment_days: 14, full_payment_days_before_departure: 7,
    }), { dueDate: '06.01.2027', fullPaymentDueDate: null });
});

test('calendar deadlines cross leap days and daylight saving boundaries', () => {
    assert.equal(paymentDeadlines('28.02.2028', { datum_polaska: null, proforma_payment_days: 1 }).dueDate, '29.02.2028');
    assert.equal(paymentDeadlines('28.03.2026', { datum_polaska: null, proforma_payment_days: 2 }).dueDate, '30.03.2026');
});

test('issue dates follow Sarajevo around UTC midnight in winter and summer', () => {
    assert.equal(agencyDate(new Date('2026-12-22T23:30:00Z')), '2026-12-23');
    assert.equal(agencyDate(new Date('2026-06-22T22:30:00Z')), '2026-06-23');
});

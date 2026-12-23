import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { fileURLToPath } from 'node:url';
import { after, before, test } from 'node:test';
import { build } from 'esbuild';
import puppeteer from 'puppeteer';

let browser;
let server;
let origin;

before(async () => {
    const root = fileURLToPath(new URL('../../', import.meta.url));
    const bundle = await build({
        stdin: {
            contents: `
                import React, { useState } from 'react';
                import { createRoot } from 'react-dom/client';
                import { DateInput } from '@/components/ui/date-input';
                import { InvoicePdfDocument, ContractPdfDocument } from '@/lib/pdf-documents';
                const payload = {
                    title: 'Predračun rate', number: 'TEST-1', date: '09.12.2026', isProforma: true,
                    company: {}, arrangement: { sifra: 'TEST', naziv_putovanja: 'Trip', destinacija: 'Sarajevo',
                        datum_polaska: '2026-12-30', datum_povratka: '2027-01-02',
                        proforma_payment_days: 3, full_payment_days_before_departure: 7 },
                    selectedClient: {}, lineItems: [], totals: null, travelers: [], totalAmount: 250,
                };
                function text(node) {
                    if (node == null || typeof node === 'boolean') return '';
                    if (typeof node !== 'object') return String(node);
                    if (Array.isArray(node)) return node.map(text).join('');
                    return text(node.props?.children);
                }
                window.proformaText = text(InvoicePdfDocument({ payload }));
                window.paidText = text(InvoicePdfDocument({ payload: { ...payload, isProforma: false } }));
                window.contractText = text(ContractPdfDocument({ payload }));
                function App() {
                    const [date, setDate] = useState('2026-12-09');
                    const [submitted, setSubmitted] = useState('');
                    return <form onSubmit={event => { event.preventDefault(); setSubmitted(date); }}>
                        <label htmlFor="date">Datum predračuna</label>
                        <DateInput id="date" name="date" value={date} onValueChange={setDate} required />
                        <output id="value">{date}</output><output id="submitted">{submitted}</output>
                        <button id="save" type="submit">Sačuvaj</button>
                        <button id="reset" type="button" onClick={() => setDate('2027-01-02')}>Reset</button>
                    </form>;
                }
                createRoot(document.getElementById('root')).render(<App />);
            `,
            loader: 'tsx',
            resolveDir: root,
        },
        alias: { '@': `${root}resources/js` },
        bundle: true,
        write: false,
        format: 'iife',
        jsx: 'automatic',
        define: { 'process.env.NODE_ENV': '"test"' },
    });
    server = createServer((request, response) => {
        if (request.url === '/app.js') {
            response.setHeader('Content-Type', 'text/javascript');
            response.end(bundle.outputFiles[0].text);
        } else {
            response.setHeader('Content-Type', 'text/html');
            response.end(
                '<div id="root"></div><script src="/app.js"></script>',
            );
        }
    });
    await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
    origin = `http://127.0.0.1:${server.address().port}`;
    browser = await puppeteer.launch({
        headless: true,
        args: ['--no-sandbox'],
    });
});

after(async () => {
    await browser?.close();
    if (server) await new Promise((resolve) => server.close(resolve));
});

test('PDF previews use the required proforma wording and formatted travel dates', async () => {
    const page = await browser.newPage();
    try {
        await page.goto(origin);
        await page.waitForSelector('#date');
        const texts = await page.evaluate(() => [
            window.proformaText,
            window.paidText,
            window.contractText,
        ]);
        assert.match(texts[0], /Rok uplate tekućeg predračuna: 12\.12\.2026/);
        assert.match(
            texts[0],
            /Kompletno plaćanje mora biti završeno do: 23\.12\.2026/,
        );
        for (const text of texts) {
            assert.match(text, /Termin: 30\.12\.2026 - 02\.01\.2027/);
            assert.doesNotMatch(text, /2026-12-30|2027-01-02/);
        }
        assert.doesNotMatch(texts[1], /tekućeg predračuna|Kompletno plaćanje/);
    } finally {
        await page.close();
    }
});

test('date fields show dd.mm.yyyy and submit ISO values under an English browser locale', async () => {
    const page = await browser.newPage();
    try {
        await page.goto(origin);
        await page.waitForSelector('#date');
        assert.equal(
            await page.$eval('#date', (input) => input.value),
            '09.12.2026',
        );
        await page.click('#date', { clickCount: 3 });
        await page.type('#date', '13.12.2026');
        await page.click('#save');
        assert.equal(
            await page.$eval('#submitted', (node) => node.textContent),
            '2026-12-13',
        );
        assert.equal(
            await page.$eval('form', (form) => new FormData(form).get('date')),
            '2026-12-13',
        );

        await page.click('#date', { clickCount: 3 });
        await page.type('#date', '31.02.2026');
        await page.click('#save');
        assert.equal(
            await page.$eval('#date', (input) => input.checkValidity()),
            false,
        );
        assert.equal(
            await page.$eval('#submitted', (node) => node.textContent),
            '2026-12-13',
        );

        // Exercise the calendar's real change handler after an invalid typed date.
        await page.$eval('input[type="date"]', (input) => {
            Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value').set.call(input, '2026-12-20');
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.dispatchEvent(new Event('change', { bubbles: true }));
        });
        assert.equal(await page.$eval('#date', (input) => input.value), '20.12.2026');
        assert.equal(await page.$eval('#date', (input) => input.checkValidity()), true);

        await page.click('#reset');
        assert.equal(
            await page.$eval('#date', (input) => input.value),
            '02.01.2027',
        );
        assert.equal(
            await page.$eval('#date', (input) => input.checkValidity()),
            true,
        );
        await page.click('#date', { clickCount: 3 });
        await page.keyboard.press('Backspace');
        assert.equal(
            await page.$eval('#value', (node) => node.textContent),
            '',
        );
        assert.equal(
            await page.$eval('#date', (input) => input.checkValidity()),
            false,
        );
    } finally {
        await page.close();
    }
});

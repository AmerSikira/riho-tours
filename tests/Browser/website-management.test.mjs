import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { after, before, test } from 'node:test';
import { fileURLToPath } from 'node:url';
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
                import React from 'react';
                import { createRoot } from 'react-dom/client';
                import Form from '@/pages/website/arrangements/form';
                const editing = location.pathname === '/edit';
                const aranzman = editing ? { id: 'original', sifra: 'OLD', naziv_putovanja: 'Original trip' } : null;
                const content = editing ? {
                    title: 'Existing public title', slug: 'existing-public-title',
                    short_description: '<p>Existing short description</p>', long_description: '<p>Existing details</p>',
                    itinerary: [{ title: 'Arrival', description: '<p>Day one</p>' }],
                    included_items: ['<p>Hotel</p>'], excluded_items: ['<p>Lunch</p>'], excursions: ['<p>Tour</p>'],
                    categories: ['Europe'], tags: ['Family'], status: 'draft', main_image_url: null, gallery_media: [],
                } : null;
                createRoot(document.getElementById('root')).render(<Form aranzman={aranzman} websiteContent={content} websiteCategories={['Europe']} websiteTags={['Family']} />);
            `,
            loader: 'tsx',
            resolveDir: root,
        },
        alias: { '@': `${root}resources/js` },
        plugins: [
            {
                name: 'isolate-inertia-transport',
                setup(plugin) {
                    // Render the real form and editor; replace only the application shell and Inertia transport.
                    plugin.onResolve({ filter: /^@inertiajs\/react$/ }, () => ({
                        path: 'inertia',
                        namespace: 'harness',
                    }));
                    plugin.onResolve(
                        { filter: /layouts\/app-layout$/ },
                        () => ({ path: 'layout', namespace: 'harness' }),
                    );
                    plugin.onLoad(
                        { filter: /.*/, namespace: 'harness' },
                        ({ path }) => ({
                            loader: 'tsx',
                            resolveDir: root,
                            contents:
                                path === 'layout'
                                    ? 'export default function Layout({children}) { return <main>{children}</main>; }'
                                    : `
                            import { useState, useRef } from 'react';
                            export function Head() { return null; }
                            export function useForm(initial) {
                                const [data, update] = useState(initial);
                                const transform = useRef(value => value);
                                return {
                                    data, errors: {}, processing: false, recentlySuccessful: false, progress: null,
                                    setData: (key, value) => update(current => typeof key === 'string' ? { ...current, [key]: value } : key),
                                    setDefaults() {},
                                    transform(callback) { transform.current = callback; },
                                    post(url) { window.lastSubmission = { url, data: transform.current(data) }; },
                                };
                            }
                        `,
                        }),
                    );
                },
            },
        ],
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
        } else if (request.url.startsWith('/website/aranzmani/pretraga')) {
            response.setHeader('Content-Type', 'application/json');
            const query = new URL(
                request.url,
                'http://localhost',
            ).searchParams.get('q');

            if (query === 'Error') {
                response.statusCode = 500;
                response.end('{}');
            } else {
                response.end(
                    JSON.stringify({
                        data:
                            query === 'Empty'
                                ? []
                                : [
                                      {
                                          id: 'replacement',
                                          sifra: 'NEW',
                                          naziv_putovanja: 'Replacement trip',
                                          plan_putovanja:
                                              '<p>Operational itinerary</p>',
                                          has_website_content: false,
                                      },
                                      {
                                          id: 'occupied',
                                          sifra: 'USED',
                                          naziv_putovanja: 'Occupied trip',
                                          has_website_content: true,
                                      },
                                  ],
                    }),
                );
            }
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

    if (server) {
        await new Promise((resolve) => server.close(resolve));
    }
});

async function search(page, query) {
    await page.click('[role="combobox"]', { clickCount: 3 });
    await page.type('[role="combobox"]', query);
}

test('creating website content selects an existing operational trip with keyboard autocomplete and renders the existing fields', async () => {
    const page = await browser.newPage();

    try {
        await page.setViewport({ width: 390, height: 844 });
        await page.goto(origin);
        await page.waitForSelector('[role="combobox"]');
        assert.equal(await page.$('#website-title'), null);
        await search(page, 'Replacement');
        await page.waitForSelector('[role="option"]');
        assert.equal(
            await page.$$eval('[role="option"]', (options) => options.length),
            1,
        );
        await page.keyboard.press('ArrowDown');
        await page.keyboard.press('Enter');
        await page.waitForSelector('#website-title');
        assert.equal(
            await page.$eval('#website-title', (input) => input.value),
            'Replacement trip',
        );
        assert.equal(
            await page.$eval('#website-slug', (input) => input.value),
            'replacement-trip',
        );
        assert.equal(
            await page.$eval('[role="combobox"]', (input) =>
                input.getAttribute('aria-expanded'),
            ),
            'false',
        );
        const text = await page.$eval('main', (main) => main.textContent);

        for (const label of [
            'Kratki opis',
            'Duži opis',
            'Program putovanja',
            'Nije uključeno u cijenu',
            'Uključene stavke',
            'Fakultativni izleti',
            'Glavna slika',
            'Galerija',
            'Website kategorije',
            'Website oznake',
        ]) {
            assert.ok(
                text.includes(label),
                `Existing field is rendered: ${label}`,
            );
        }

        assert.ok(text.includes('Operational itinerary'));
        assert.equal(
            await page.$eval('#website-image', (input) => input.type),
            'file',
        );
        assert.equal(
            await page.$eval('#website-gallery', (input) => input.multiple),
            true,
        );
        await page.click('button[type="submit"]');
        assert.equal(
            await page.evaluate(() => window.lastSubmission.url),
            '/aranzmani/replacement/website-informacije',
        );
        assert.equal(
            await page.evaluate(() => window.lastSubmission.data.title),
            'Replacement trip',
        );
    } finally {
        await page.close();
    }
});

test('editing preselects the linked trip and relinking preserves edited website fields and original save endpoint', async () => {
    const page = await browser.newPage();

    try {
        await page.goto(`${origin}/edit`);
        await page.waitForSelector('#website-title');
        assert.equal(
            await page.$eval('[role="combobox"]', (input) => input.value),
            'Original trip (OLD)',
        );
        assert.equal(
            await page.$eval('#website-title', (input) => input.value),
            'Existing public title',
        );
        await page.click('#website-title', { clickCount: 3 });
        await page.type('#website-title', 'Edited public title');
        await search(page, 'Replacement');
        await page.waitForSelector('[role="option"] button');
        await page.click('[role="option"] button');
        assert.equal(
            await page.$eval('#website-title', (input) => input.value),
            'Edited public title',
        );
        await page.click('button[type="submit"]');
        const saved = await page.evaluate(() => window.lastSubmission);
        assert.equal(saved.url, '/aranzmani/original/website-informacije');
        assert.equal(saved.data.arrangement_id, 'replacement');
        assert.equal(saved.data.title, 'Edited public title');
        assert.deepEqual(saved.data.categories, ['Europe']);
        assert.deepEqual(saved.data.tags, ['Family']);
        assert.equal(saved.data.itinerary[0].title, 'Arrival');
        assert.equal(saved.data.status, 'draft');
    } finally {
        await page.close();
    }
});

test('autocomplete exposes empty and failed searches without creating an operational trip', async () => {
    const page = await browser.newPage();

    try {
        await page.goto(origin);
        await page.waitForSelector('[role="combobox"]');
        await search(page, 'Empty');
        await page.waitForFunction(() =>
            document
                .querySelector('[role="status"]')
                ?.textContent.includes('Nema dostupnih'),
        );
        assert.equal(await page.$('#website-title'), null);
        await search(page, 'Error');
        await page.waitForFunction(() =>
            document
                .querySelector('[role="status"]')
                ?.textContent.includes('Pretraga nije uspjela'),
        );
        assert.equal(await page.$('#website-title'), null);
        await page.keyboard.press('Escape');
        assert.equal(
            await page.$eval('[role="combobox"]', (input) =>
                input.getAttribute('aria-expanded'),
            ),
            'false',
        );
        assert.equal(
            await page.evaluate(() => window.lastSubmission),
            undefined,
        );
    } finally {
        await page.close();
    }
});

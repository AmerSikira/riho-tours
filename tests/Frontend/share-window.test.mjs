import assert from 'node:assert/strict';
import { afterEach, test } from 'node:test';
import { openPreparedShareWindow } from '../../resources/js/lib/share-window.ts';

afterEach(() => {
    delete globalThis.window;
});

test('reserves the tab before delayed preparation and navigates it with the complete link', async () => {
    const events = [];
    const shareWindow = {
        closed: false,
        opener: {},
        location: { replace: (url) => events.push(url) },
    };
    globalThis.window = {
        open: () => {
            events.push('open');

            return shareWindow;
        },
    };
    let completePreparation;
    const preparation = new Promise((resolve) => {
        completePreparation = resolve;
    });
    const opening = openPreparedShareWindow(() => {
        events.push('prepare');

        return preparation;
    });

    assert.deepEqual(events, ['open', 'prepare']);
    assert.equal(shareWindow.opener, null);
    const url =
        'https://wa.me/38761111222?text=' +
        encodeURIComponent('Ugovor https://example.com/pdf?signature=abc123');
    completePreparation(url);
    await opening;
    assert.deepEqual(events, ['open', 'prepare', url]);
});

test('reports popup blocking before preparing a share', async () => {
    globalThis.window = { open: () => null };
    let prepared = false;

    await assert.rejects(
        openPreparedShareWindow(async () => {
            prepared = true;

            return 'https://example.com';
        }),
        /Preglednik je blokirao/,
    );
    assert.equal(prepared, false);
});

test('closes the reserved tab and propagates preparation errors', async () => {
    let closed = false;
    globalThis.window = {
        open: () => ({
            close: () => {
                closed = true;
            },
        }),
    };
    const failure = new Error('Share failed');

    await assert.rejects(
        openPreparedShareWindow(async () => {
            throw failure;
        }),
        failure,
    );
    assert.equal(closed, true);
});

test('does not navigate a tab the user closed during preparation', async () => {
    globalThis.window = {
        open: () => ({
            closed: true,
            location: {
                replace: () => assert.fail('Closed tab was navigated'),
            },
        }),
    };

    await openPreparedShareWindow(async () => 'https://example.com');
});

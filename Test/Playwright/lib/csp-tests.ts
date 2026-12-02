import {
    test,
    expect,
    configureCsp,
    openHomepage,
    openUncacheablePage,
    isPubliclyCacheable,
    getEnforcedScriptSrc,
    getFixtureScript,
    getMagentoInitScript,
    expectScriptExecuted,
    expectScriptNotExecuted,
    collectCspViolations,
    getViolatedScripts,
    fixtureScripts,
    bodyMarkup,
    unprocessedScript,
    unmarkedScripts,
    sha256,
    requestMarkerPattern,
    blockCacheScripts,
    openPageWithCachedBlock,
    getCachedBlockRenderId,
    countHashes,
    InlineScriptMode,
} from './csp';

const modes: InlineScriptMode[] = ['nonce', 'hash'];

/**
 * Shared test cases for Luma and Hyva, so both themes are covered with the very same assertions
 */
export function defineCspUtilitiesTests(theme: string) {
    test('adds a CSP nonce to marked inline scripts in nonce mode', async function ({page}) {
        await configureCsp(page, 'nonce', theme);
        const response = await openUncacheablePage(page);
        const scriptSrc = await getEnforcedScriptSrc(response);

        for (const datasetKey of Object.values(fixtureScripts)) {
            const script = await getFixtureScript(page, datasetKey);
            expect(script.nonce, `Nonce of ${datasetKey}`).not.toBe('');
            expect(script.marker, `Marker of ${datasetKey}`).toBeNull();
            expect(scriptSrc).toContain(`'nonce-${script.nonce}'`);
            await expectScriptExecuted(page, datasetKey);
        }
    });

    test('falls back to CSP hashes on publicly cacheable pages in nonce mode', async function ({page}) {
        await configureCsp(page, 'nonce', theme);
        const response = await openHomepage(page);
        test.skip(false === await isPubliclyCacheable(response), 'The full page cache is disabled');
        const scriptSrc = await getEnforcedScriptSrc(response);

        for (const datasetKey of Object.values(fixtureScripts)) {
            const script = await getFixtureScript(page, datasetKey);
            expect(script.nonce, `Nonce of ${datasetKey}`).toBe('');
            expect(scriptSrc, `Hash of ${datasetKey}`).toContain(`'sha256-${sha256(script.content)}'`);
            await expectScriptExecuted(page, datasetKey);
        }
    });

    test('adds a CSP hash of inline scripts in hash mode', async function ({page}) {
        await configureCsp(page, 'hash', theme);
        const response = await openHomepage(page);
        const scriptSrc = await getEnforcedScriptSrc(response);

        for (const datasetKey of Object.values(fixtureScripts)) {
            const script = await getFixtureScript(page, datasetKey);
            expect(script.nonce, `Nonce of ${datasetKey}`).toBe('');
            expect(script.marker, `Marker of ${datasetKey}`).toBeNull();
            expect(scriptSrc, `Hash of ${datasetKey}`).toContain(`'sha256-${sha256(script.content)}'`);
            await expectScriptExecuted(page, datasetKey);
        }
    });

    test('adds no CSP hashes when inline scripts are allowed in hash mode', async function ({page}) {
        await configureCsp(page, 'hash', theme, true);
        const response = await openHomepage(page);
        const scriptSrc = await getEnforcedScriptSrc(response);

        expect(scriptSrc).toContain(`'unsafe-inline'`);
        for (const datasetKey of Object.values(fixtureScripts)) {
            const script = await getFixtureScript(page, datasetKey);
            expect(script.nonce, `Nonce of ${datasetKey}`).toBe('');
            expect(scriptSrc, `Hash of ${datasetKey}`).not.toContain(`'sha256-${sha256(script.content)}'`);
            await expectScriptExecuted(page, datasetKey);
        }
    });

    test('generates a fresh nonce for every request in nonce mode', async function ({page}) {
        await configureCsp(page, 'nonce', theme);

        await openUncacheablePage(page);
        const firstNonce = (await getFixtureScript(page, fixtureScripts.plain)).nonce;
        await openUncacheablePage(page);
        const secondNonce = (await getFixtureScript(page, fixtureScripts.plain)).nonce;

        expect(firstNonce).not.toBe('');
        expect(secondNonce).not.toBe('');
        expect(secondNonce).not.toBe(firstNonce);
    });

    test('hashes inline scripts with CRLF line endings like the browser in hash mode', async function ({page}) {
        await configureCsp(page, 'hash', theme);
        const response = await openHomepage(page);
        const scriptSrc = await getEnforcedScriptSrc(response);

        expect(await response.text(), 'CRLF line endings of the fixture script').toMatch(/\r\n\s*window\.cspUtilitiesCrlf = /);

        const script = await getFixtureScript(page, fixtureScripts.crlf);
        expect(script.content).not.toContain('\r');
        expect(scriptSrc).toContain(`'sha256-${sha256(script.content)}'`);
        await expectScriptExecuted(page, fixtureScripts.crlf);
    });

    test('keeps hashes of other pages out of the CSP header with cached blocks in hash mode', async function ({page}) {
        await configureCsp(page, 'hash', theme);
        const cacheId = 'issue4' + Date.now() + Math.random().toString(36).slice(2);

        const homeResponse = await openPageWithCachedBlock(page, '/', cacheId);
        const homeScriptSrc = await getEnforcedScriptSrc(homeResponse);
        const homeScript = await getFixtureScript(page, blockCacheScripts.page);
        const cachedScript = await getFixtureScript(page, blockCacheScripts.cached);
        const renderId = await getCachedBlockRenderId(page);
        expect(homeScriptSrc).toContain(`'sha256-${sha256(homeScript.content)}'`);
        expect(homeScriptSrc).toContain(`'sha256-${sha256(cachedScript.content)}'`);

        const cartResponse = await openPageWithCachedBlock(page, '/checkout/cart/', cacheId);
        const cartScriptSrc = await getEnforcedScriptSrc(cartResponse);
        const cartScript = await getFixtureScript(page, blockCacheScripts.page);
        expect(await getCachedBlockRenderId(page), 'Block was not loaded from the block_html cache').toBe(renderId);
        expect(cartScript.content).not.toBe(homeScript.content);
        expect(cartScriptSrc).toContain(`'sha256-${sha256(cartScript.content)}'`);
        expect(cartScriptSrc, 'Hash of the cached block').toContain(`'sha256-${sha256(cachedScript.content)}'`);
        expect(cartScriptSrc, 'Hash of the homepage').not.toContain(`'sha256-${sha256(homeScript.content)}'`);
        await expectScriptExecuted(page, blockCacheScripts.page);
        await expectScriptExecuted(page, blockCacheScripts.cached);

        const secondHomeResponse = await openPageWithCachedBlock(page, '/', cacheId);
        const secondHomeScriptSrc = await getEnforcedScriptSrc(secondHomeResponse);
        expect(await getCachedBlockRenderId(page), 'Block was not loaded from the block_html cache').toBe(renderId);
        expect(secondHomeScriptSrc, 'Hash of the cart').not.toContain(`'sha256-${sha256(cartScript.content)}'`);
        expect(countHashes(secondHomeScriptSrc), 'Number of hashes on the homepage').toBe(countHashes(homeScriptSrc));
        await expectScriptExecuted(page, blockCacheScripts.cached);
    });

    for (const mode of modes) {
        test(`never leaks the marker of the current request in ${mode} mode`, async function ({page}) {
            await configureCsp(page, mode, theme);
            const response = await openHomepage(page);

            expect(await response.text()).not.toMatch(requestMarkerPattern);
            for (const datasetKey of Object.values(fixtureScripts)) {
                expect((await getFixtureScript(page, datasetKey)).marker, `Marker of ${datasetKey}`).toBeNull();
            }
        });

        test(`adds a nonce or hash to inline scripts of allowlisted blocks in ${mode} mode`, async function ({page}) {
            await configureCsp(page, mode, theme);
            const response = await openUncacheablePage(page);
            const scriptSrc = await getEnforcedScriptSrc(response);

            const script = await getFixtureScript(page, fixtureScripts.allowlisted);
            if (mode === 'nonce') {
                expect(script.nonce).not.toBe('');
                expect(scriptSrc).toContain(`'nonce-${script.nonce}'`);
            } else {
                expect(script.nonce).toBe('');
                expect(scriptSrc).toContain(`'sha256-${sha256(script.content)}'`);
            }

            await expectScriptExecuted(page, fixtureScripts.allowlisted);
        });

        test(`leaves script markup inside an inline script body untouched in ${mode} mode`, async function ({page}) {
            await configureCsp(page, mode, theme);
            await openHomepage(page);

            await expectScriptExecuted(page, fixtureScripts.bodyMarkup);
            expect(await page.evaluate(() => (window as any).cspUtilitiesBodyMarkup)).toBe(bodyMarkup);

            const script = await getFixtureScript(page, fixtureScripts.bodyMarkup);
            expect(script.content).not.toContain('nonce=');
        });

        test(`only blocks unprocessed and unmarked inline scripts in ${mode} mode`, async function ({page}) {
            await collectCspViolations(page);
            await configureCsp(page, mode, theme);
            await openHomepage(page);

            for (const datasetKey of [unprocessedScript, ...Object.values(unmarkedScripts)]) {
                await expect.poll(() => getViolatedScripts(page), `CSP violation of ${datasetKey}`)
                    .toContainEqual(expect.stringContaining(`dataset.${datasetKey} = `));
                await expectScriptNotExecuted(page, datasetKey);
            }

            const violatedScripts = await getViolatedScripts(page);
            for (const datasetKey of Object.values(fixtureScripts)) {
                await expectScriptExecuted(page, datasetKey);
                expect(
                    violatedScripts.filter(script => script.includes(`dataset.${datasetKey} = `)),
                    `CSP violations of ${datasetKey}`
                ).toEqual([]);
            }
        });

        test(`adds a nonce or hash to flagged blocks served from the block cache in ${mode} mode`, async function ({page}) {
            await collectCspViolations(page);
            await configureCsp(page, mode, theme);
            await openUncacheablePage(page);
            const firstScript = await getFixtureScript(page, fixtureScripts.cached);

            const response = await openUncacheablePage(page);
            const scriptSrc = await getEnforcedScriptSrc(response);
            const script = await getFixtureScript(page, fixtureScripts.cached);

            expect(await response.text()).not.toMatch(/data-csp-utilities\s*=\s*["']?s:/i);
            expect(script.marker).toBeNull();
            if (mode === 'nonce') {
                expect(script.nonce).not.toBe('');
                expect(script.nonce).not.toBe(firstScript.nonce);
                expect(scriptSrc).toContain(`'nonce-${script.nonce}'`);
            } else {
                expect(script.nonce).toBe('');
                expect(scriptSrc).toContain(`'sha256-${sha256(script.content)}'`);
            }

            await expectScriptExecuted(page, fixtureScripts.cached);
            expect(
                (await getViolatedScripts(page)).filter(violated => violated.includes(`dataset.${fixtureScripts.cached} = `)),
                'CSP violations of the cached fixture script'
            ).toEqual([]);
        });

        test(`leaves non-JavaScript scripts alone in ${mode} mode`, async function ({page}) {
            await configureCsp(page, mode, theme);
            const response = await openHomepage(page);
            const scriptSrc = await getEnforcedScriptSrc(response);

            const magentoInitScript = await getMagentoInitScript(response);
            expect(magentoInitScript.openingTag).toBe('<script type="text/x-magento-init">');
            expect(scriptSrc).not.toContain(`'sha256-${sha256(magentoInitScript.content)}'`);
        });
    }
}

import {test, expect, Page, Response} from '@playwright/test';
import {createHash} from 'crypto';

export const HYVA_THEME = 'Hyva/default-csp';
export const LUMA_THEME = 'Magento/luma';

export type InlineScriptMode = 'nonce' | 'hash';

export const fixtureScripts = {
    plain: 'cspUtilitiesPlain',
    textJavascript: 'cspUtilitiesTextJavascript',
    bodyMarkup: 'cspUtilitiesBodyMarkup',
    flagged: 'cspUtilitiesFlagged',
    cached: 'cspUtilitiesDirectlyCached',
    multiline: 'cspUtilitiesMultiline',
    crlf: 'cspUtilitiesCrlf',
    allowlisted: 'cspUtilitiesAllowlisted',
};

/**
 * A marker attribute with a token of the current request, which must never end up in the delivered HTML
 */
export const requestMarkerPattern = /data-csp-utilities\s*=\s*["']?[a-f0-9]{32}/i;

/**
 * Rendered through ReplaceInlineScripts, but without the marker of the current request, so CSP must block them
 */
export const unmarkedScripts = {
    unmarked: 'cspUtilitiesUnmarked',
    forged: 'cspUtilitiesForged',
};

/**
 * Script markup inside the body of the bodyMarkup fixture script, which must be left untouched
 */
export const bodyMarkup = '<script src="/csp-utilities.js"></script>';

/**
 * Rendered without ReplaceInlineScripts, so CSP must block it
 */
export const unprocessedScript = 'cspUtilitiesUnprocessed';

export const magentoInitMarker = 'cspUtilitiesMagentoInit';

const token = () => process.env.TEST_TOKEN;

/**
 * Configure the inline script mode and the theme, with CSP enforced on the storefront
 *
 * Inline scripts are disallowed by default, because Magento leaves out all nonces and hashes when 'unsafe-inline'
 * is allowed.
 *
 * The Loki_FunctionalTests configure endpoint resets the theme to Magento/luma when `theme` is missing,
 * so the theme is passed with every call.
 */
export async function configureCsp(page: Page, mode: InlineScriptMode, theme: string, inlineAllowed: boolean = false) {
    const response = await page.request.post('/loki_functional_tests/index/configure?token=' + token(), {
        form: {
            config: JSON.stringify({
                theme,
                config: {
                    'csp_utilities/settings/inline_script_mode': mode,
                    'csp/mode/storefront/report_only': 0,
                    'csp/policies/storefront/scripts/inline': inlineAllowed ? 1 : 0,
                },
            }),
        },
    });

    const body = await response.text();
    let data: any;
    try {
        data = JSON.parse(body);
    } catch (error) {
        throw new Error(`Configure endpoint returned no JSON (status ${response.status()}): ${body.slice(0, 500)}`);
    }

    if (data.error) {
        throw new Error('Configure error: ' + data.error);
    }

    const themeErrors: string[] = data.result?.theme?.errors ?? [];
    test.skip(themeErrors.some(error => error.includes('not found')), `Theme "${theme}" is not installed`);
    expect(themeErrors, 'Configure theme errors').toEqual([]);
}

/**
 * Open the homepage, bypassing the full page cache, so the CSP header belongs to this very rendering
 */
export async function openHomepage(page: Page): Promise<Response> {
    return openPage(page, '/');
}

/**
 * Open the cart page, which is never cached, so nonces are always used in nonce mode
 */
export async function openUncacheablePage(page: Page): Promise<Response> {
    return openPage(page, '/checkout/cart/');
}

/**
 * Rendered only with the csp_utilities_cache parameter: a page-specific script and a block_html cached block
 * (stored per parameter value) containing a script
 */
export const blockCacheScripts = {
    page: 'cspUtilitiesPage',
    cached: 'cspUtilitiesCached',
};

export async function openPageWithCachedBlock(page: Page, path: string, cacheId: string): Promise<Response> {
    return openPage(page, path, '&csp_utilities_cache=' + cacheId);
}

/**
 * Return the ID of the rendering of the cached block, which stays the same as long as it is loaded from cache
 */
export async function getCachedBlockRenderId(page: Page): Promise<string> {
    const renderId = await page.locator('#csp-utilities-cached').getAttribute('data-render-id');
    expect(renderId, 'Render ID of the cached block').toBeTruthy();
    return renderId!;
}

export function countHashes(scriptSrc: string): number {
    return (scriptSrc.match(/'sha256-/g) ?? []).length;
}

async function openPage(page: Page, path: string, query: string = ''): Promise<Response> {
    const response = await page.goto(path + '?csp_utilities=' + Date.now() + query);
    expect(response, `Response of ${path}`).not.toBeNull();
    expect(response!.status()).toBe(200);
    return response!;
}

/**
 * Magento only sends public cache headers when the full page cache is enabled and the page is cacheable
 */
export async function isPubliclyCacheable(response: Response): Promise<boolean> {
    const cacheControl = (await response.headerValue('cache-control')) ?? '';
    return cacheControl.split(',').map(value => value.trim().toLowerCase()).includes('public');
}

export async function getEnforcedScriptSrc(response: Response): Promise<string> {
    const headers = await response.headersArray();
    const policies = headers
        .filter(header => header.name.toLowerCase() === 'content-security-policy')
        .map(header => header.value);
    expect(policies.length, 'Enforced Content-Security-Policy header').toBeGreaterThan(0);

    const scriptSrc = policies.join(';')
        .split(';')
        .map(directive => directive.trim())
        .filter(directive => directive.startsWith('script-src '));
    expect(scriptSrc.length, 'script-src directive').toBeGreaterThan(0);

    return scriptSrc.join(' ');
}

/**
 * Return the fixture script that sets the given body dataset key
 */
export async function getFixtureScript(page: Page, datasetKey: string): Promise<{content: string, nonce: string, marker: string | null}> {
    const scripts = await page.evaluate(key => Array.from(document.querySelectorAll('script'))
        .filter(script => (script.textContent ?? '').includes(`document.body.dataset.${key} = `))
        .map(script => ({
            content: script.textContent ?? '',
            nonce: script.nonce,
            marker: script.getAttribute('data-csp-utilities'),
        })), datasetKey);
    expect(scripts.length, `Fixture script for ${datasetKey} (is Yireo_CspUtilitiesTestFixture enabled?)`).toBe(1);

    return scripts[0];
}

export async function expectScriptExecuted(page: Page, datasetKey: string) {
    await expect.poll(
        () => page.evaluate(key => document.body.dataset[key], datasetKey),
        `Inline script ${datasetKey} was executed`
    ).toBe('executed');
}

export async function expectScriptNotExecuted(page: Page, datasetKey: string) {
    expect(
        await page.evaluate(key => document.body.dataset[key], datasetKey),
        `Inline script ${datasetKey} was blocked`
    ).toBeUndefined();
}

/**
 * Record CSP violations of the next navigation; for inline scripts, the event target is the blocked script element
 */
export async function collectCspViolations(page: Page) {
    await page.addInitScript(() => {
        const violations: string[] = [];
        (window as any).cspUtilitiesViolations = violations;
        document.addEventListener('securitypolicyviolation', event => {
            if (event.target instanceof HTMLScriptElement) {
                violations.push(event.target.textContent ?? '');
            }
        });
    });
}

export async function getViolatedScripts(page: Page): Promise<string[]> {
    return page.evaluate(() => (window as any).cspUtilitiesViolations ?? []);
}

/**
 * Return the opening tag and content of the x-magento-init fixture script from the server HTML,
 * because Luma removes x-magento-init scripts from the DOM once processed
 */
export async function getMagentoInitScript(response: Response): Promise<{openingTag: string, content: string}> {
    const html = await response.text();
    const matches = Array.from(html.matchAll(/(<script\b[^>]*>)([^<]*)<\/script>/gi))
        .filter(match => match[2].includes(magentoInitMarker));
    expect(matches.length, 'x-magento-init fixture script').toBe(1);

    return {openingTag: matches[0][1], content: matches[0][2]};
}

export function sha256(content: string): string {
    return createHash('sha256').update(content, 'utf8').digest('base64');
}

export {test, expect};

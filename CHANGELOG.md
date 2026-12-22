# Changelog
All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.2.2] - 22 December 2026
### Fixed
- Inline script CSP handling now respects the current store's full-page cache configuration when detecting Varnish.

## [1.2.1] - 10 December 2026
### Fixed
- Marked inline scripts in cached blocks that are not themselves flagged (but contain flagged child output) are now signed and processed for the current response's nonce/hash policy, instead of being blocked or leaking marker metadata into other cache consumers (#5)
- Inline scripts inside HTML comments, `<noscript>`, `<textarea>`, `<style>` and similar elements are no longer picked up as scripts needing a nonce or hash
- Identical marked scripts appearing more than once in a block are now each handled correctly

### Changed
- README explains `block_html` caching of flagged blocks and warns against caching an ancestor block around a flagged child in nonce mode

## [1.2.0] - 02 December 2026
### Fixed
- Marked inline scripts in blocks that opt in to CSP handling are no longer blocked when served from the `block_html` cache (#5). Clear `block_html` after rotating the Magento crypt key.

### Added
- Blocks that process their own marked scripts can use `replaceMarkedOrSigned()` to support `block_html` caching.

## [1.1.1] - 01 December 2026
### Fixed
- Inline scripts of pages served from the built-in Full Page Cache were blocked, because their CSP hashes were lost on a cache hit
- CSP hashes of cached `block_html` blocks piled up in the `script-src` header of other pages (like the checkout) until the header got too large for the proxy (#3, #4); run `bin/magento cache:clean block_html` after upgrading to remove old entries
- Pages whose `script-src` allows `'unsafe-inline'` no longer generate CSP hashes
- Scripts with Windows (CRLF) line endings were blocked in hash mode
- On Magento 2.4.6 (no `CspNonceProvider`), nonce mode now falls back to hashes instead of leaving marked scripts blocked

## [1.1.0] - 25 November 2026
### Added
- Blocks can opt in via the `csp_utilities` block argument: only inline scripts carrying the per-request marker of the new `CspMarker` ViewModel then receive a nonce or hash (`ReplaceInlineScripts::replaceMarked()`)
- `ReplaceInlineScripts::replaceScripts()` to add nonces or hashes to a given set of already trusted scripts
- In nonce mode, hashes are used on pages cached by the Full Page Cache, so nonces are no longer shared between visitors (unless `Yireo_PageCacheCspNonceRegenerator` regenerates them)

### Deprecated
- `ReplaceInlineScripts::replace()`, because it also trusts scripts injected into the HTML; blocks listed in `allowedBlocks` still use it

### Security
- Elements like `<script-data>` were treated as scripts and turned into executable scripts with a valid nonce (YIREO-CSP-UTILITIES-2026-001)
- External scripts with a `src` attribute received a nonce, bypassing the host whitelist of `script-src`

### Fixed
- Script markup inside an inline script body (like `document.write`) also received a nonce attribute, altering the JavaScript (#2)
- Closing tags with whitespace, quoted `>` characters in attributes and `type=module` scripts were not handled properly
- Unknown inline script modes in the configuration now fall back to nonce mode

## [1.0.2] - 06 November 2026
### Fixed
- Allow manual blocks via DI type of `allowedBlocks` arguments
- Declare Magento_Config dependency for ACL and system configuration
- Verify CSP enforcement, fresh nonces and skipped non-JS scripts for Luma and Hyva
- Cover ReplaceInlineScripts, nonce generation and config edge cases
- Add Yireo_CspUtilities::config resource used by system configuration
- Match type and nonce as whole attributes, compare type case-insensitively
- Declare module dependencies and pass trim() characters explicitly
- Read inline script mode in store scope
- Strip script tags with attributes before calculating CSP hash
- Create FetchPolicy directly instead of runtime-generated FetchPolicyFactory

## [1.0.1] - 10 March 2025
### Fixed
- Potential regex fail could cause PHP notice

## [1.0.0] - 23 August 2024
- Initial release

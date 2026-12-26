#!/usr/bin/env node
/**
 * Tuedion Cookie bundle builder.
 *
 * Builds the two production files that the plugin loads when debug mode is off:
 *   assets/public/js/tuedion-cookie.bundle.min.js
 *   assets/public/css/tuedion-cookie.bundle.min.css
 * and the minified inline script for the page head (Google Consent Mode):
 *   assets/public/js/consent-mode-head.min.js
 *
 * Every input is shipped, readable, inside the plugin:
 *   - assets/vendor/cookieconsent/<version>/  upstream dist files, copied byte for byte
 *   - assets/vendor/iframemanager/<version>/  upstream dist files, copied byte for byte
 *   - assets/public/js/*.js and assets/public/css/tuedion-cookie.css, minified with esbuild
 *
 * Versions come from the constants in tuedion-cookie.php, so the PHP loader and the
 * bundle always point at the same vendor folders.
 *
 * Usage:
 *   npm run build            write both bundles
 *   npm run check:bundle     exit with code 1 if the committed bundles differ from a fresh build
 *   npm start                rebuild when a source file changes
 */

'use strict';

const fs = require('fs');
const path = require('path');
const esbuild = require('esbuild');

const ROOT = path.resolve(__dirname, '..');
const MAIN_FILE = 'tuedion-cookie.php';
const OUT_JS = 'assets/public/js/tuedion-cookie.bundle.min.js';
const OUT_CSS = 'assets/public/css/tuedion-cookie.bundle.min.css';
const SCOPE_SRC = 'assets/public/js/consent-scope.js';
const HEAD_SRC = 'assets/public/js/consent-mode-head.js';
const OUT_HEAD = 'assets/public/js/consent-mode-head.min.js';

// The minifier must not introduce newer syntax than the sources use.
const JS_TARGET = 'es2017';
const CSS_TARGET = ['chrome87', 'edge88', 'firefox78', 'safari14'];

/**
 * Read a text file relative to the plugin root, without BOM and with LF line endings.
 */
function readText(relPath) {
    let text = fs.readFileSync(path.join(ROOT, relPath), 'utf8');
    if (text.charCodeAt(0) === 0xfeff) {
        text = text.slice(1);
    }
    return text.replace(/\r\n/g, '\n');
}

/**
 * Read a string constant defined with define('NAME', 'value') in the main plugin file.
 */
function readConstant(php, name) {
    const match = php.match(new RegExp("define\\(\\s*'" + name + "'\\s*,\\s*'([^']+)'\\s*\\)"));
    if (!match) {
        throw new Error('Constant ' + name + ' not found in ' + MAIN_FILE);
    }
    return match[1];
}

function readVersions() {
    const php = readText(MAIN_FILE);
    return {
        plugin: readConstant(php, 'TUEDION_COOKIE_VERSION'),
        cookieconsent: readConstant(php, 'TUEDION_COOKIE_COOKIECONSENT_VERSION'),
        iframemanager: readConstant(php, 'TUEDION_COOKIE_IFRAMEMANAGER_VERSION'),
    };
}

/**
 * Source lists in bundle order: libraries first, then the consent rules, the event
 * bridge, the Google Consent Mode bridge, the placeholder guard, the cookie cleaner,
 * the bootstrap and the persistent trigger.
 * The consent rules come before the files that use them.
 */
function sourceLists(v) {
    return {
        js: [
            { file: 'assets/vendor/cookieconsent/' + v.cookieconsent + '/cookieconsent.umd.js', minify: false },
            { file: 'assets/vendor/iframemanager/' + v.iframemanager + '/iframemanager.js', minify: false },
            { file: SCOPE_SRC, minify: true },
            { file: 'assets/public/js/event-bridge.js', minify: true },
            { file: 'assets/public/js/google-consent-mode.js', minify: true },
            { file: 'assets/public/js/placeholder-guard.js', minify: true },
            { file: 'assets/public/js/cookie-cleaner.js', minify: true },
            { file: 'assets/public/js/bootstrap.js', minify: true },
            { file: 'assets/public/js/persistent-trigger.js', minify: true },
        ],
        css: [
            { file: 'assets/vendor/cookieconsent/' + v.cookieconsent + '/cookieconsent.css', minify: false },
            { file: 'assets/vendor/iframemanager/' + v.iframemanager + '/iframemanager.css', minify: false },
            { file: 'assets/public/css/tuedion-cookie.css', minify: true },
        ],
    };
}

function minifyJs(code, file) {
    return esbuild.transformSync(code, {
        loader: 'js',
        minify: true,
        target: JS_TARGET,
        charset: 'utf8',
        legalComments: 'inline',
        sourcefile: file,
    }).code.trim();
}

function minifyCss(code, file) {
    return esbuild.transformSync(code, {
        loader: 'css',
        minify: true,
        target: CSS_TARGET,
        charset: 'utf8',
        legalComments: 'inline',
        sourcefile: file,
    }).code.trim();
}

/**
 * Build both bundles in memory and return their contents.
 */
function build() {
    const v = readVersions();
    const lists = sourceLists(v);
    const credits = 'Orest Bida CookieConsent ' + v.cookieconsent + ' (MIT) & IframeManager ' + v.iframemanager + ' (MIT)';
    const sourceNote = 'Readable sources: assets/vendor, assets/public | Build: scripts/build-bundle.js';

    const jsParts = lists.js.map(function (src) {
        const code = readText(src.file).trim();
        return src.minify ? minifyJs(code, src.file) : code;
    });
    const jsBanner = '/*! Tuedion Cookie Unified Bundle v' + v.plugin + ' | (c) Tuedion | ' + credits + ' | ' + sourceNote + ' */';
    // A leading semicolon before each part stops one file's last expression from joining the next file.
    const js = [jsBanner].concat(jsParts).join('\n;') + '\n';

    const cssParts = lists.css.map(function (src) {
        const code = readText(src.file).trim();
        return src.minify ? minifyCss(code, src.file) : code;
    });
    const cssBanner = '/*! Tuedion Cookie Unified Stylesheet v' + v.plugin + ' | (c) Tuedion | ' + credits + ' | ' + sourceNote + ' */';
    const css = [cssBanner].concat(cssParts).join('\n') + '\n';

    const headBanner = '/*! Tuedion Cookie consent rules v' + v.plugin + ' | Readable sources: ' + SCOPE_SRC + ', ' + HEAD_SRC + ' | Build: scripts/build-bundle.js */';
    const head = [headBanner, minifyJs(readText(SCOPE_SRC).trim(), SCOPE_SRC), minifyJs(readText(HEAD_SRC).trim(), HEAD_SRC)].join('\n') + '\n';

    return {
        versions: v,
        lists: lists,
        outputs: [
            { file: OUT_JS, content: js },
            { file: OUT_CSS, content: css },
            { file: OUT_HEAD, content: head },
        ],
    };
}

function writeOutputs(result) {
    result.outputs.forEach(function (out) {
        fs.writeFileSync(path.join(ROOT, out.file), out.content, 'utf8');
        console.log('wrote ' + out.file + ' (' + Buffer.byteLength(out.content, 'utf8') + ' bytes)');
    });
}

/**
 * Compare a fresh build with the files on disk. Returns the list of stale files.
 */
function checkOutputs(result) {
    return result.outputs.filter(function (out) {
        const target = path.join(ROOT, out.file);
        return !fs.existsSync(target) || readText(out.file) !== out.content;
    }).map(function (out) {
        return out.file;
    });
}

function watch() {
    let timer = null;
    let watched = [];

    function rebuild() {
        try {
            const result = build();
            writeOutputs(result);
            watched.forEach(function (w) { w.close(); });
            watched = result.lists.js.concat(result.lists.css).map(function (src) { return src.file; })
                .concat([MAIN_FILE, HEAD_SRC])
                .map(function (file) {
                    return fs.watch(path.join(ROOT, file), function () {
                        clearTimeout(timer);
                        timer = setTimeout(rebuild, 150);
                    });
                });
        } catch (error) {
            console.error('build failed: ' + error.message);
        }
    }

    rebuild();
    console.log('watching sources, press Ctrl+C to stop');
}

function main(argv) {
    if (argv.includes('--watch')) {
        watch();
        return;
    }

    const result = build();

    if (argv.includes('--check')) {
        const stale = checkOutputs(result);
        if (stale.length > 0) {
            console.error('Bundle out of date: ' + stale.join(', ') + '. Run "npm run build".');
            process.exitCode = 1;
            return;
        }
        console.log('Bundles are up to date.');
        return;
    }

    writeOutputs(result);
}

main(process.argv.slice(2));

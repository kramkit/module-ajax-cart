'use strict';

const {readFileSync, writeFileSync} = require('node:fs');
const {resolve} = require('node:path');
const {gzipSync} = require('node:zlib');
const {minify} = require('terser');
const CleanCSS = require('clean-css');

const check = process.argv.includes('--check');
const files = ['js/quick-view.js', 'js/cart.js', 'js/product-fields.js', 'js/variants.js', 'css/quick-view.css'];

async function build() {
    for (const [name, version] of [['terser', '5.44.1'], ['clean-css', '5.3.3']]) {
        if (require(name + '/package.json').version !== version) {
            throw new Error('Use ' + name + '@' + version);
        }
    }
    for (const file of files) {
        const source = readFileSync(resolve(__dirname, 'frontend', file), 'utf8');
        const target = resolve(__dirname, '../view/frontend/web', file);
        let output;
        if (file.endsWith('.js')) {
            const result = await minify(source, {
                ecma: 2020,
                compress: {passes: 3},
                mangle: true,
                format: {comments: false}
            });
            output = result.code;
        } else {
            const result = new CleanCSS({level: 1, rebase: false}).minify(source);
            if (result.errors.length || result.warnings.length) {
                throw new Error([...result.errors, ...result.warnings].join('\n'));
            }
            output = result.styles;
        }
        if (!output) {
            throw new Error('Empty output for ' + file);
        }
        output += '\n';
        if (check && readFileSync(target, 'utf8') !== output) {
            throw new Error('Rebuild ' + file + ' with node dev/build-assets.cjs');
        }
        if (!check) {
            writeFileSync(target, output);
        }
        console.log(file, Buffer.byteLength(output), 'bytes,', gzipSync(output, {level: 9}).length, 'gzip bytes');
    }
}

build().catch(error => {
    console.error(error.message);
    process.exitCode = 1;
});

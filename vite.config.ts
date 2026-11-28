import {defineConfig, transformWithEsbuild, type Plugin} from "vite";

const SOURCE_DIR = "src/resources/";

// true = also remove console.warn/console.error from the minified file.
// Smaller, but failures (missing or rejected icons) become silent.
const STRIP_CONSOLE = false;

/**
 * Vite never strips whitespace from ES library output (it protects tree-shaking
 * annotations) and re-prints code that is already minified. This plugin runs in
 * `generateBundle`, after every other transform, so nothing re-formats its result.
 * The output is a single default export, so a full minify pass is safe.
 */
const fullMinify = (): Plugin => ({
    name: "full-minify",
    apply: "build",
    async generateBundle(_options, bundle) {
        for (const file of Object.values(bundle)) {
            if (file.type !== "chunk") continue;

            const result = await transformWithEsbuild(file.code, file.fileName, {
                minify: true,
                format: "esm",
                // "esnext" keeps `with {type: "json"}` on the JSON imports.
                target: "esnext",
                legalComments: "none",
                drop: STRIP_CONSOLE ? ["console"] : []
            });

            file.code = result.code;
        }
    }
});

// `vite build`                      -> icon-picker.min.js  (minified, one line)
// `vite build --mode unminified`    -> icon-picker.js      (readable)
//
// The icon JSON files are NOT bundled: the output keeps
// `import ... from "./outline.json" with {type: "json"}` and expects the JSON next to it.
export default defineConfig(({mode}) => {
    const minified = mode !== "unminified";

    return {
        publicDir: false,
        plugins: minified ? [fullMinify()] : [],
        build: {
            outDir: SOURCE_DIR,
            // Must stay false: the output directory is also the source directory,
            // and the second build must not delete the files of the first one.
            emptyOutDir: false,
            target: "esnext",
            // Always false: minification is done by the `full-minify` plugin above.
            minify: false,
            sourcemap: false,
            lib: {
                entry: `${SOURCE_DIR}icon-picker.ts`,
                formats: ["es"],
                fileName: () => `icon-picker${minified ? ".min" : ""}.js`
            },
            rollupOptions: {
                external: [/\.json$/],
                output: {
                    // "assert" is the old, removed syntax; browsers and Node need "with".
                    importAttributesKey: "with"
                }
            }
        }
    };
});

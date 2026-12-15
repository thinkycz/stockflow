import { readFileSync, statSync } from 'node:fs';
const root = 'public/build/';
const manifest = JSON.parse(readFileSync(root + 'manifest.json', 'utf8'));
const bytes = (file) => statSync(root + file).size;
const js = new Set(
    Object.values(manifest)
        .map((entry) => entry.file)
        .filter((file) => file.endsWith('.js')),
);
function budget(name, actual, baseline) {
    console.log(name, actual, 'bytes');
    if (actual > baseline * 1.1)
        throw new Error(
            name + ' exceeds 10% growth against the December 15 baseline',
        );
}
budget(
    'JavaScript',
    [...js].reduce((sum, file) => sum + bytes(file), 0),
    1923243,
);
budget('App entry', bytes(manifest['resources/js/app.ts'].file), 76380);
budget(
    'Dashboard',
    bytes(manifest['resources/js/pages/Dashboard.vue'].file),
    27130,
);
const seen = new Set();
function visit(key) {
    if (seen.has(key)) return;
    seen.add(key);
    if (
        key.includes('features/reports/') ||
        key.includes('pages/reports/') ||
        manifest[key].file.includes('ManagementReport')
    )
        throw new Error('Unexpected management report dependency ' + key);
    for (const imported of manifest[key].imports ?? []) visit(imported);
}
visit('resources/js/pages/Dashboard.vue');
visit('resources/js/app.ts');

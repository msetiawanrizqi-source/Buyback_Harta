import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { runInNewContext } from 'node:vm';

const source = readFileSync(new URL('../../resources/js/filament/sweet-alert.js', import.meta.url), 'utf8')
    .replace(/^import Swal from 'sweetalert2';\r?\n/, '');

function createSweetAlertHandler() {
    const dialogs = [];
    const window = {};
    const document = {
        documentElement: { classList: { contains: () => false } },
        body: { classList: { contains: () => false } },
        addEventListener() {},
        createElement() {
            let text = '';

            return {
                set textContent(value) {
                    text = value;
                },
                get innerHTML() {
                    return text.replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;');
                },
            };
        },
    };
    const Swal = {
        fire: async (options) => {
            dialogs.push(options);

            return {};
        },
    };

    runInNewContext(source, { document, Swal, window });

    return { dialogs, window };
}

test('QC confirmation displays the final score and avoids unnecessary zeros and duplicate recommendations', async () => {
    const { dialogs, window } = createSweetAlertHandler();

    await window.confirmQcInspectionSave({
        call: async () => ({
            recommendationScore: 66.66,
            recommendationLabel: 'Layak QC',
            recommendationText: 'Layak QC',
        }),
    });

    assert.match(dialogs[0].html, /<p>Skor akhir<\/p><strong>66,66 \/ 100<\/strong>/);
    assert.doesNotMatch(dialogs[0].html, /Total bobot hasil QC|%<\/strong>/);
    assert.equal((dialogs[0].html.match(/Layak QC/g) ?? []).length, 1);

    await window.confirmQcInspectionSave({
        call: async () => ({
            recommendationScore: 100,
            recommendationLabel: 'Lolos',
            recommendationText: 'Lolos',
        }),
    });

    assert.match(dialogs[1].html, /<p>Skor akhir<\/p><strong>100 \/ 100<\/strong>/);
    assert.doesNotMatch(dialogs[1].html, /Total bobot hasil QC|%<\/strong>/);
    assert.doesNotMatch(dialogs[1].html, /100,00 \/ 100/);
    assert.equal((dialogs[1].html.match(/Lolos/g) ?? []).length, 1);

    await window.confirmQcInspectionSave({
        call: async () => ({
            recommendationScore: 83.5,
            recommendationLabel: null,
            recommendationText: null,
        }),
    });

    assert.match(dialogs[2].html, /<p>Skor akhir<\/p><strong>83,5 \/ 100<\/strong>/);
});

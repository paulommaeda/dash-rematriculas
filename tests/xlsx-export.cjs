/** node tests/xlsx-export.cjs [saida.xlsx]; sem dependências. Gera uma planilha de exemplo e valida a estrutura do ZIP. */
const fs = require('fs');
const path = require('path');
const zlib = require('zlib');
const assert = require('assert/strict');
const window = {};
new Function('window', 'TextEncoder', fs.readFileSync(path.join(__dirname, '../dashboard-rematriculas/assets/js/xlsx-writer.js'), 'utf8'))(window, TextEncoder);

const columns = [
    {title: 'RA', type: 'text'}, {title: 'Nome', type: 'text'}, {title: 'Data', type: 'date'},
    {title: 'Valor', type: 'money'}, {title: 'Parcelas', type: 'int'}, {title: 'Obs', type: 'text'},
];
const rows = [
    ['000123', 'JOÃO & MARIA <teste>', '2026-11-13', 1350, 12, '=SOMA(A1)'],
    ['NOV-1', 'Ação "çõ"', '', 1189.5, 10, 'linha1\nlinha2\u0001'],
];

(async () => {
    const blob = window.DRJXlsx.build('Rematrículas', columns, rows);
    const bytes = Buffer.from(await blob.arrayBuffer());
    if (process.argv[2]) fs.writeFileSync(process.argv[2], bytes);

    // Lê o ZIP pelo diretório central e confere CRC de cada parte.
    const end = bytes.lastIndexOf(Buffer.from([0x50, 0x4B, 0x05, 0x06]));
    const count = bytes.readUInt16LE(end + 10);
    let offset = bytes.readUInt32LE(end + 16);
    const files = {};
    for (let i = 0; i < count; i++) {
        assert.equal(bytes.readUInt32LE(offset), 0x02014B50);
        const size = bytes.readUInt32LE(offset + 20), nameLength = bytes.readUInt16LE(offset + 28), local = bytes.readUInt32LE(offset + 42);
        const crc = bytes.readUInt32LE(offset + 16);
        const name = bytes.toString('utf8', offset + 46, offset + 46 + nameLength);
        const start = local + 30 + bytes.readUInt16LE(local + 26);
        const content = bytes.subarray(start, start + size);
        assert.equal(zlib.crc32 ? zlib.crc32(content) : crc, crc, 'CRC de ' + name);
        files[name] = content.toString('utf8');
        offset += 46 + nameLength;
    }
    assert.deepEqual(Object.keys(files).sort(), ['[Content_Types].xml', '_rels/.rels', 'xl/_rels/workbook.xml.rels', 'xl/styles.xml', 'xl/workbook.xml', 'xl/worksheets/sheet1.xml']);
    const sheet = files['xl/worksheets/sheet1.xml'];
    assert.match(sheet, /<t xml:space="preserve">000123<\/t>/, 'RA preservado como texto');
    assert.match(sheet, /JOÃO &amp; MARIA &lt;teste&gt;/, 'texto escapado');
    assert.match(sheet, /<c r="C2" s="3"><v>46339<\/v><\/c>/, 'data como número de série');
    assert.match(sheet, /<c r="D3" s="2"><v>1189.5<\/v><\/c>/, 'valor monetário numérico');
    assert.ok(!sheet.includes('\u0001'), 'caracteres de controle removidos');
    assert.ok(!sheet.includes('<c r="C3"'), 'data vazia omitida');
    assert.match(sheet, /<autoFilter ref="A1:F3"\/>/);
    assert.match(files['xl/workbook.xml'], /name="Rematrículas"/);
    console.log('OK planilha xlsx válida (' + bytes.length + ' bytes)');
})().catch(error => { console.error(error); process.exit(1); });

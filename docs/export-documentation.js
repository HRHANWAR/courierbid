#!/usr/bin/env node
/**
 * Export CourierBid_Project_Documentation.md to DOCX and PDF when local tools
 * are available. Preferred path: Pandoc. Fallback path: LibreOffice from a
 * generated HTML file. If neither is installed, the script exits with clear
 * instructions and does not pretend exports were created.
 */
const fs = require('fs');
const path = require('path');
const { spawnSync } = require('child_process');

const docsDir = __dirname;
const markdown = path.join(docsDir, 'CourierBid_Project_Documentation.md');
const html = path.join(docsDir, 'CourierBid_Project_Documentation.html');
const docx = path.join(docsDir, 'CourierBid_Project_Documentation.docx');
const pdf = path.join(docsDir, 'CourierBid_Project_Documentation.pdf');

function commandExists(command) {
  const result = spawnSync(process.platform === 'win32' ? 'where' : 'which', [command], { encoding: 'utf8' });
  return result.status === 0;
}

function run(command, args) {
  return spawnSync(command, args, { stdio: 'inherit', shell: process.platform === 'win32' });
}

function markdownToHtml(source) {
  return `<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>CourierBid Project Documentation</title>
<style>
body{font-family:Arial,sans-serif;line-height:1.55;max-width:980px;margin:40px auto;color:#111827}
h1,h2,h3{color:#1e3a5f}
table{border-collapse:collapse;width:100%;margin:16px 0}
th,td{border:1px solid #d1d5db;padding:8px;text-align:left;vertical-align:top}
code{background:#f3f4f6;padding:2px 4px;border-radius:4px}
</style>
</head>
<body>
${source
  .replace(/&/g, '&amp;')
  .replace(/</g, '&lt;')
  .replace(/>/g, '&gt;')
  .replace(/^### (.*)$/gm, '<h3>$1</h3>')
  .replace(/^## (.*)$/gm, '<h2>$1</h2>')
  .replace(/^# (.*)$/gm, '<h1>$1</h1>')
  .replace(/\n\n/g, '</p><p>')
  .replace(/^\|(.+)\|$/gm, '<pre>|$1|</pre>')}
</body>
</html>`;
}

if (!fs.existsSync(markdown)) {
  console.error(`Missing source file: ${markdown}`);
  process.exit(1);
}

if (commandExists('pandoc')) {
  const docxResult = run('pandoc', [markdown, '-o', docx]);
  const pdfResult = run('pandoc', [markdown, '-o', pdf]);
  process.exit(docxResult.status === 0 && pdfResult.status === 0 ? 0 : 1);
}

const source = fs.readFileSync(markdown, 'utf8');
fs.writeFileSync(html, markdownToHtml(source));

const office = commandExists('soffice') ? 'soffice' : (commandExists('libreoffice') ? 'libreoffice' : '');
if (office) {
  const docxResult = run(office, ['--headless', '--convert-to', 'docx', '--outdir', docsDir, html]);
  const pdfResult = run(office, ['--headless', '--convert-to', 'pdf', '--outdir', docsDir, html]);
  process.exit(docxResult.status === 0 && pdfResult.status === 0 ? 0 : 1);
}

console.error('DOCX/PDF export tools were not found. Install Pandoc or LibreOffice, then run: node docs/export-documentation.js');
console.error(`HTML fallback was written to: ${html}`);
process.exit(2);

import {readFileSync, writeFileSync} from 'node:fs';
import {dirname, resolve} from 'node:path';
import {fileURLToPath} from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));
const root = resolve(here, '../..');
const sidebarPath = resolve(here, '../sidebars.ts');
const readmePath = resolve(root, 'README.md');
const siteBase = 'https://managingwp.github.io/tec-bot-guard';

const sidebar = readFileSync(sidebarPath, 'utf8');
const categories = [];
const categoryRe =
  /\{\s*type:\s*'category',\s*label:\s*'([^']+)',[\s\S]*?items:\s*\[([^\]]*)\]/g;

for (const match of sidebar.matchAll(categoryRe)) {
  const label = match[1];
  const ids = [...match[2].matchAll(/'([^']+)'/g)].map((item) => item[1]);
  if (ids.length > 0) {
    categories.push({label, id: ids[0]});
  }
}

if (categories.length === 0) {
  throw new Error('No sidebar categories found in sidebars.ts');
}

const rows = [
  '<!-- BEGIN docs-index -->',
  '| Section | Start here |',
  '|---------|------------|',
  ...categories.map(
    ({label, id}) => `| ${label} | ${siteBase}/${id} |`,
  ),
  '<!-- END docs-index -->',
];

const readme = readFileSync(readmePath, 'utf8');
const blockRe = /<!-- BEGIN docs-index -->[\s\S]*?<!-- END docs-index -->/;
if (!blockRe.test(readme)) {
  throw new Error('README.md has no docs-index marker pair');
}

writeFileSync(readmePath, readme.replace(blockRe, rows.join('\n')));
console.log(`Updated docs-index in ${readmePath}`);

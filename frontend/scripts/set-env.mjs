import { writeFileSync } from 'node:fs';
import { resolve } from 'node:path';

const rawApiUrl = (process.env.API_URL || '').trim();

if (!rawApiUrl) {
  console.log('[set-env] Variable API_URL no definida; se mantiene environment.prod.ts sin cambios.');
  process.exit(0);
}

let normalized = rawApiUrl.replace(/\/+$/, '');
if (/^https?:\/\//i.test(normalized) && !normalized.endsWith('/api')) {
  normalized = `${normalized}/api`;
}

const targetPath = resolve(process.cwd(), 'src/environments/environment.prod.ts');
const content = `export const environment = {\n  production: true,\n  apiUrl: ${JSON.stringify(normalized)},\n};\n`;

writeFileSync(targetPath, content, 'utf8');
console.log(`[set-env] environment.prod.ts configurado con apiUrl = ${normalized}`);

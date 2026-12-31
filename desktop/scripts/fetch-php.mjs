import { existsSync, mkdirSync, rmSync, chmodSync, writeFileSync, readFileSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import path from 'node:path';
import os from 'node:os';
import { fileURLToPath } from 'node:url';
import AdmZip from 'adm-zip';

/**
 * Unduh runtime PHP statis (static-php-cli) untuk OS/arsitektur saat ini
 * ke desktop/php-runtime/php(.exe). Runtime ini ikut dipaketkan electron-builder
 * lewat extraResources, sehingga aplikasi desktop tidak butuh PHP terinstal.
 *
 * Versi: PHP 8.4.8 (ekstensi termasuk pdo_sqlite, sqlite3, session, openssl, sockets).
 */

const PHP_VERSION = '8.4.8';
const BASE = 'https://dl.static-php.dev/static-php-cli';

const here = path.dirname(fileURLToPath(import.meta.url));
const outDir = path.join(here, '..', 'php-runtime');
const exeName = process.platform === 'win32' ? 'php.exe' : 'php';
const target = path.join(outDir, exeName);

if (existsSync(target) && !process.argv.includes('--force')) {
  console.log('[fetch-php] Runtime sudah ada:', target);
  process.exit(0);
}

function archName() {
  if (process.arch === 'x64') return 'x86_64';
  if (process.arch === 'arm64') return 'aarch64';
  throw new Error('Arsitektur tidak didukung: ' + process.arch);
}

function sourceUrl() {
  const arch = archName();
  if (process.platform === 'win32') {
    return { url: `${BASE}/windows/spc-max/php-${PHP_VERSION}-cli-win.zip`, kind: 'zip' };
  }
  if (process.platform === 'linux') {
    return { url: `${BASE}/common/php-${PHP_VERSION}-cli-linux-${arch}.tar.gz`, kind: 'tar.gz' };
  }
  if (process.platform === 'darwin') {
    return { url: `${BASE}/common/php-${PHP_VERSION}-cli-macos-${arch}.tar.gz`, kind: 'tar.gz' };
  }
  throw new Error('Platform tidak didukung: ' + process.platform);
}

async function download(url, dest) {
  console.log('[fetch-php] Mengunduh', url);
  const res = await fetch(url, { redirect: 'follow' });
  if (!res.ok) throw new Error(`HTTP ${res.status} saat mengunduh ${url}`);
  const buf = Buffer.from(await res.arrayBuffer());
  writeFileSync(dest, buf);
  console.log('[fetch-php] Selesai:', (buf.length / 1024 / 1024).toFixed(1), 'MB');
}

mkdirSync(outDir, { recursive: true });
if (existsSync(target)) rmSync(target, { force: true });

const { url, kind } = sourceUrl();
const tmp = path.join(os.tmpdir(), 'ontmode-php-' + PHP_VERSION + (kind === 'zip' ? '.zip' : '.tar.gz'));
await download(url, tmp);

if (kind === 'zip') {
  const zip = new AdmZip(readFileSync(tmp));
  const entry = zip.getEntries().find((e) => e.entryName.toLowerCase() === 'php.exe');
  if (!entry) throw new Error('php.exe tidak ada di dalam arsip.');
  writeFileSync(target, entry.getData());
} else {
  execFileSync('tar', ['-xzf', tmp, '-C', outDir], { stdio: 'inherit' });
  if (!existsSync(target)) throw new Error('Binary php tidak ditemukan setelah ekstrak.');
  chmodSync(target, 0o755);
}
rmSync(tmp, { force: true });

try {
  const v = execFileSync(target, ['-r', 'echo PHP_VERSION;'], { encoding: 'utf8' }).trim();
  console.log(`[fetch-php] OK: ${target} (PHP ${v})`);
} catch (e) {
  console.warn('[fetch-php] Runtime tersimpan, tapi gagal dijalankan di mesin ini:', e.message);
}

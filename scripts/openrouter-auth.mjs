import { randomBytes, createHash } from 'node:crypto';
import { access, chmod, readFile, rename, rm, writeFile } from 'node:fs/promises';
import { spawnSync } from 'node:child_process';

const pkcePath = '.openrouter-pkce';
const keyName = 'OPENROUTER_API_KEY';

function git(...args) {
  return spawnSync('git', args, { encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] });
}

function isTracked(file) {
  return git('ls-files', '--error-unmatch', '--', file).status === 0;
}

async function ensureIgnored(file, ignoreFile = '.gitignore') {
  if (git('check-ignore', '-q', '--', file).status === 0) return;

  const contents = await readFile(ignoreFile, 'utf8').catch((error) => {
    if (error.code === 'ENOENT') return '';
    throw error;
  });
  const entry = file.replaceAll('\\', '/');
  const updated = `${contents}${contents && !contents.endsWith('\n') ? '\n' : ''}${entry}\n`;
  await writeFile(ignoreFile, updated, { mode: 0o600 });
}

async function start() {
  const verifier = randomBytes(32).toString('base64url');
  const challenge = createHash('sha256').update(verifier).digest('base64url');
  await writeFile(pkcePath, verifier, { mode: 0o600 });
  await chmod(pkcePath, 0o600);

  const params = new URLSearchParams({
    code_challenge: challenge,
    code_challenge_method: 'S256',
    key_label: 'Abaad Gaar Khata',
    limit: '10',
    expiration: '30-days',
  });
  console.log(`https://openrouter.ai/auth?${params.toString()}`);
}

async function finish(code) {
  if (!code) throw new Error('Usage: node scripts/openrouter-auth.mjs finish <code>');

  const keyFile = isTracked('.env') ? '.env.local' : '.env';
  if (isTracked(keyFile)) {
    throw new Error(`${keyFile} is tracked; refusing to write an API key to it.`);
  }
  await ensureIgnored(keyFile);
  if (isTracked(keyFile) || git('check-ignore', '-q', '--', keyFile).status !== 0) {
    throw new Error(`Could not ensure ${keyFile} is untracked and ignored.`);
  }

  if (await access('Dockerfile').then(() => true, () => false)) {
    await ensureIgnored(keyFile, '.dockerignore');
    await ensureIgnored(pkcePath, '.dockerignore');
  }

  const verifier = await readFile(pkcePath, 'utf8');
  const response = await fetch('https://openrouter.ai/api/v1/auth/keys', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      code,
      code_verifier: verifier,
      code_challenge_method: 'S256',
    }),
  });

  if (response.status === 400 || response.status === 403) {
    console.error('The code was invalid, expired, or already used. A fresh authorization link follows.');
    await start();
    return;
  }
  if (!response.ok) throw new Error(`OpenRouter key exchange failed (HTTP ${response.status}).`);

  const payload = await response.json();
  if (typeof payload.key !== 'string' || !payload.key) {
    throw new Error('OpenRouter key exchange response did not contain a key.');
  }

  const existing = await readFile(keyFile, 'utf8').catch((error) => {
    if (error.code === 'ENOENT') return '';
    throw error;
  });
  const lines = existing.split(/\r?\n/);
  const keyLines = lines.filter((line) => line.startsWith(`${keyName}=`));
  const replacement = `${keyName}=${payload.key}`;
  if (keyLines.length) {
    const firstKeyLine = lines.findIndex((line) => line.startsWith(`${keyName}=`));
    lines[firstKeyLine] = replacement;
    let found = false;
    for (let index = lines.length - 1; index >= 0; index--) {
      if (lines[index].startsWith(`${keyName}=`)) {
        if (index !== firstKeyLine || found) lines.splice(index, 1);
        found = true;
      }
    }
  } else {
    lines.push(replacement);
  }

  const tempPath = `${keyFile}.tmp`;
  await writeFile(tempPath, `${lines.join('\n').replace(/\n+$/, '')}\n`, { mode: 0o600 });
  await chmod(tempPath, 0o600);
  await rename(tempPath, keyFile);
  await chmod(keyFile, 0o600);
  await rm(pkcePath);
  console.log(`OpenRouter API key saved to ${keyFile}; the key was not displayed.`);
}

const [command, code] = process.argv.slice(2);
if (command === 'start') {
  await start();
} else if (command === 'finish') {
  await finish(code);
} else {
  throw new Error('Usage: node scripts/openrouter-auth.mjs <start|finish> [code]');
}

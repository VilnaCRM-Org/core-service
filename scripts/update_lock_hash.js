'use strict';

/**
 * Gives composer.lock the hash of the new composer.json.
 *
 * A release changes the version in composer.json. Without this step Composer calls the lock file
 * out of date after every release. The changelog action calls preCommit before it commits.
 */
const { createHash } = require('node:crypto');
const { readFileSync, writeFileSync } = require('node:fs');

// The keys that Composer hashes (Composer\Package\Locker::getContentHash).
const KEYS = [
  'conflict',
  'extra',
  'minimum-stability',
  'name',
  'prefer-stable',
  'provide',
  'replace',
  'repositories',
  'require',
  'require-dev',
  'version',
];

const HASH = /^( {4}"content-hash": ")[0-9a-f]{32}(",)$/m;

// PHP reads an empty object as an empty list.
const emptyObjectAsList = (key, value) =>
  value !== null && typeof value === 'object' && Object.keys(value).length === 0 ? [] : value;

const contentHash = text => {
  const composer = JSON.parse(text);
  const relevant = Object.fromEntries(
    KEYS.filter(key => (composer[key] ?? null) !== null).map(key => [key, composer[key]])
  );
  const platform = composer.config?.platform ?? null;
  // "config" stands before all other keys.
  const content = platform !== null ? { config: { platform }, ...relevant } : relevant;
  // PHP escapes slashes and everything outside ASCII.
  const json = JSON.stringify(content, emptyObjectAsList)
    .replaceAll('/', '\\/')
    .replace(/[\u0080-\uffff]/g, char => `\\u${char.charCodeAt(0).toString(16).padStart(4, '0')}`);

  return createHash('md5').update(json).digest('hex');
};

exports.preCommit = () => {
  const lock = readFileSync('composer.lock', 'utf8');
  if (!HASH.test(lock)) {
    throw new Error('composer.lock has no content-hash.');
  }

  const hash = contentHash(readFileSync('composer.json', 'utf8'));
  writeFileSync('composer.lock', lock.replace(HASH, `$1${hash}$2`));
};

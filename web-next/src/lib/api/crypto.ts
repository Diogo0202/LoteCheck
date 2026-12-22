export const RSA_SUITE = "RSA-OAEP-256-A256GCM";
export const ECC_SUITE = "ECDH-P256-HKDF-SHA256-A256GCM";

export type CryptoDirection = "c2s" | "s2c" | "rest" | "file";
export type CryptoEnvelope = {
  v: 1;
  suite: string;
  kid: string;
  rid: string;
  iv: string;
  ciphertext: string;
  tag: string;
  wrapped_key?: string;
  salt?: string;
  epk?: string;
};
export type RecipientKeyPair = { publicKey: string; privateKey: CryptoKey; kid: string };

/** Bytes sobre um ArrayBuffer comum: é o que a WebCrypto aceita como BufferSource no lib do TS 5.7+. */
type Bytes = Uint8Array<ArrayBuffer>;

const encoder = new TextEncoder();
const decoder = new TextDecoder();
const MAX_PLAINTEXT_BYTES = 16 * 1024 * 1024;

export async function generateRsaRecipientKeyPair(): Promise<RecipientKeyPair> {
  const pair = await subtle().generateKey(
    { name: "RSA-OAEP", modulusLength: 3072, publicExponent: new Uint8Array([1, 0, 1]), hash: "SHA-256" },
    false,
    ["encrypt", "decrypt"],
  ) as CryptoKeyPair;
  const publicKey = encodeBase64Url(await subtle().exportKey("spki", pair.publicKey));

  return { publicKey, privateKey: pair.privateKey, kid: await publicKeyFingerprint(publicKey) };
}

export async function generateEccRecipientKeyPair(): Promise<RecipientKeyPair> {
  const pair = await subtle().generateKey({ name: "ECDH", namedCurve: "P-256" }, false, ["deriveBits"]) as CryptoKeyPair;
  const publicKey = encodeBase64Url(await subtle().exportKey("spki", pair.publicKey));

  return { publicKey, privateKey: pair.privateKey, kid: await publicKeyFingerprint(publicKey) };
}

export async function publicKeyFingerprint(publicKey: string): Promise<string> {
  return encodeBase64Url(await subtle().digest("SHA-256", decodeBase64Url(publicKey)));
}

export async function encryptRsaPayload(
  plaintext: string | Uint8Array,
  publicKey: string,
  kid: string,
  context: string,
  direction: CryptoDirection = "c2s",
): Promise<CryptoEnvelope> {
  const data = bytes(plaintext);
  validatePayload(data, context, direction);
  const recipient = await subtle().importKey("spki", decodeBase64Url(publicKey), { name: "RSA-OAEP", hash: "SHA-256" }, false, ["encrypt"]);
  const aes = randomBytes(32);
  const rid = randomBytes(16);
  const iv = randomBytes(12);
  const wrappedKey = new Uint8Array(await subtle().encrypt({ name: "RSA-OAEP" }, recipient, aes));
  const aad = await makeAad(RSA_SUITE, kid, rid, context, direction, wrappedKey);
  const encrypted = new Uint8Array(await subtle().encrypt({ name: "AES-GCM", iv, additionalData: aad, tagLength: 128 }, await importAes(aes), data));

  return envelope(RSA_SUITE, kid, rid, iv, encrypted, { wrapped_key: wrappedKey });
}

export async function decryptRsaPayload(
  value: CryptoEnvelope,
  privateKey: CryptoKey,
  context: string,
  direction: CryptoDirection = "c2s",
): Promise<Uint8Array> {
  const parts = decodeEnvelope(value, RSA_SUITE, ["wrapped_key"]);
  validateContext(context, direction);
  const aes = await subtle().decrypt({ name: "RSA-OAEP" }, privateKey, parts.wrapped_key!);
  if (aes.byteLength !== 32) throw new Error("Envelope criptográfico inválido.");
  const aad = await makeAad(RSA_SUITE, parts.kid, parts.rid, context, direction, parts.wrapped_key!);

  return decryptAes(parts, await importAes(aes), aad);
}

export async function encryptEccPayload(
  plaintext: string | Uint8Array,
  publicKey: string,
  kid: string,
  context: string,
  direction: CryptoDirection = "c2s",
): Promise<CryptoEnvelope> {
  const data = bytes(plaintext);
  validatePayload(data, context, direction);
  const recipient = await subtle().importKey("spki", decodeBase64Url(publicKey), { name: "ECDH", namedCurve: "P-256" }, false, []);
  const ephemeral = await subtle().generateKey({ name: "ECDH", namedCurve: "P-256" }, false, ["deriveBits"]) as CryptoKeyPair;
  const epk = new Uint8Array(await subtle().exportKey("spki", ephemeral.publicKey));
  const shared = await subtle().deriveBits({ name: "ECDH", public: recipient }, ephemeral.privateKey, 256);
  const rid = randomBytes(16);
  const salt = randomBytes(16);
  const iv = randomBytes(12);
  const aes = await deriveAes(shared, kid, rid, salt, context, direction, epk);
  const aad = await makeAad(ECC_SUITE, kid, rid, context, direction, epk, salt);
  const encrypted = new Uint8Array(await subtle().encrypt({ name: "AES-GCM", iv, additionalData: aad, tagLength: 128 }, aes, data));

  return envelope(ECC_SUITE, kid, rid, iv, encrypted, { salt, epk });
}

export async function decryptEccPayload(
  value: CryptoEnvelope,
  privateKey: CryptoKey,
  context: string,
  direction: CryptoDirection = "c2s",
): Promise<Uint8Array> {
  const parts = decodeEnvelope(value, ECC_SUITE, ["salt", "epk"]);
  validateContext(context, direction);
  const ephemeral = await subtle().importKey("spki", parts.epk!, { name: "ECDH", namedCurve: "P-256" }, false, []);
  const shared = await subtle().deriveBits({ name: "ECDH", public: ephemeral }, privateKey, 256);
  const aes = await deriveAes(shared, parts.kid, parts.rid, parts.salt!, context, direction, parts.epk!);
  const aad = await makeAad(ECC_SUITE, parts.kid, parts.rid, context, direction, parts.epk!, parts.salt!);

  return decryptAes(parts, aes, aad);
}

export function encodeBase64Url(value: ArrayBuffer | Uint8Array): string {
  const data = value instanceof Uint8Array ? value : new Uint8Array(value);
  let binary = "";
  for (let index = 0; index < data.length; index += 0x8000) {
    binary += String.fromCharCode(...data.subarray(index, index + 0x8000));
  }

  return btoa(binary).replaceAll("+", "-").replaceAll("/", "_").replace(/=+$/u, "");
}

export function decodeBase64Url(value: string): Bytes {
  if (!/^[A-Za-z0-9_-]*$/u.test(value) || value.length % 4 === 1) throw new Error("Envelope criptográfico inválido.");
  const binary = atob(value.replaceAll("-", "+").replaceAll("_", "/") + "=".repeat((4 - value.length % 4) % 4));
  const decoded = Uint8Array.from(binary, (character) => character.charCodeAt(0));
  if (encodeBase64Url(decoded) !== value) throw new Error("Envelope criptográfico inválido.");

  return decoded;
}

function subtle(): SubtleCrypto {
  if (!globalThis.crypto?.subtle) throw new Error("WebCrypto não está disponível em um contexto seguro.");

  return globalThis.crypto.subtle;
}

function bytes(value: string | Uint8Array): Bytes {
  return typeof value === "string" ? encoder.encode(value) : new Uint8Array(value);
}

function randomBytes(length: number): Bytes {
  const value = new Uint8Array(length);
  globalThis.crypto.getRandomValues(value);

  return value;
}

async function importAes(raw: ArrayBuffer | Bytes): Promise<CryptoKey> {
  return subtle().importKey("raw", raw, "AES-GCM", false, ["encrypt", "decrypt"]);
}

async function deriveAes(shared: ArrayBuffer, kid: string, rid: Bytes, salt: Bytes, context: string, direction: CryptoDirection, epk: Bytes): Promise<CryptoKey> {
  const material = await subtle().importKey("raw", shared, "HKDF", false, ["deriveKey"]);
  const info = packValues(["lotecheck/v1", kid, rid, context, direction, await sha256(epk)]);

  return subtle().deriveKey({ name: "HKDF", hash: "SHA-256", salt, info }, material, { name: "AES-GCM", length: 256 }, false, ["encrypt", "decrypt"]);
}

async function makeAad(suite: string, kid: string, rid: Bytes, context: string, direction: CryptoDirection, artifact: Bytes, salt: Bytes = new Uint8Array()): Promise<Bytes> {
  return packValues(["lotecheck/v1", suite, kid, rid, context, direction, await sha256(artifact), salt]);
}

function packValues(values: Array<string | Bytes>): Bytes {
  const parts = values.map((value) => {
    const data = bytes(value);
    const length = new Uint8Array(4);
    new DataView(length.buffer).setUint32(0, data.length, false);

    return [length, data];
  }).flat();
  const result = new Uint8Array(parts.reduce((total, part) => total + part.length, 0));
  let offset = 0;
  for (const part of parts) {
    result.set(part, offset);
    offset += part.length;
  }

  return result;
}

function envelope(suite: string, kid: string, rid: Bytes, iv: Bytes, encrypted: Bytes, extra: Record<string, Bytes>): CryptoEnvelope {
  const ciphertext = encrypted.slice(0, -16);
  const tag = encrypted.slice(-16);
  const result: CryptoEnvelope = {
    v: 1,
    suite,
    kid,
    rid: encodeBase64Url(rid),
    iv: encodeBase64Url(iv),
    ciphertext: encodeBase64Url(ciphertext),
    tag: encodeBase64Url(tag),
  };
  for (const [name, value] of Object.entries(extra)) {
    if (name === "wrapped_key") result.wrapped_key = encodeBase64Url(value);
    if (name === "salt") result.salt = encodeBase64Url(value);
    if (name === "epk") result.epk = encodeBase64Url(value);
  }

  return result;
}

function decodeEnvelope(value: CryptoEnvelope, suite: string, extra: string[]): Omit<CryptoEnvelope, "rid" | "iv" | "ciphertext" | "tag" | "wrapped_key" | "salt" | "epk"> & { rid: Bytes; iv: Bytes; ciphertext: Bytes; tag: Bytes; wrapped_key?: Bytes; salt?: Bytes; epk?: Bytes } {
  const required = ["v", "suite", "kid", "rid", "iv", "ciphertext", "tag", ...extra].sort();
  const actual = Object.keys(value).sort();
  if (JSON.stringify(actual) !== JSON.stringify(required) || value.v !== 1 || value.suite !== suite || !/^[A-Za-z0-9._:-]{1,128}$/u.test(value.kid)) {
    throw new Error("Envelope criptográfico inválido.");
  }
  if (value.ciphertext.length > MAX_PLAINTEXT_BYTES * 2 + 16) throw new Error("Envelope criptográfico inválido.");
  const parts = { ...value } as CryptoEnvelope & { rid: string | Uint8Array; iv: string | Uint8Array; ciphertext: string | Uint8Array; tag: string | Uint8Array };
  for (const field of ["rid", "iv", "ciphertext", "tag", ...extra]) {
    const current = value[field as keyof CryptoEnvelope];
    if (typeof current !== "string") throw new Error("Envelope criptográfico inválido.");
    (parts as Record<string, unknown>)[field] = decodeBase64Url(current);
  }
  if (parts.rid.length !== 16 || parts.iv.length !== 12 || parts.tag.length !== 16) throw new Error("Envelope criptográfico inválido.");
  if (parts.salt && parts.salt.length !== 16) throw new Error("Envelope criptográfico inválido.");
  if (parts.epk && (parts.epk.length < 64 || parts.epk.length > 256)) throw new Error("Envelope criptográfico inválido.");
  if (parts.wrapped_key && (parts.wrapped_key.length < 256 || parts.wrapped_key.length > 1024)) throw new Error("Envelope criptográfico inválido.");

  return parts as never;
}

async function decryptAes(parts: { rid: Bytes; iv: Bytes; ciphertext: Bytes; tag: Bytes }, aes: CryptoKey, aad: Bytes): Promise<Bytes> {
  const encrypted = concat(parts.ciphertext, parts.tag);
  const plaintext = await subtle().decrypt({ name: "AES-GCM", iv: parts.iv, additionalData: aad, tagLength: 128 }, aes, encrypted);
  if (plaintext.byteLength > MAX_PLAINTEXT_BYTES) throw new Error("Envelope criptográfico inválido.");

  return new Uint8Array(plaintext);
}

function concat(...values: Bytes[]): Bytes {
  const result = new Uint8Array(values.reduce((total, value) => total + value.length, 0));
  let offset = 0;
  for (const value of values) {
    result.set(value, offset);
    offset += value.length;
  }

  return result;
}

async function sha256(value: Bytes): Promise<Bytes> {
  return new Uint8Array(await subtle().digest("SHA-256", value));
}

function validatePayload(value: Uint8Array, context: string, direction: CryptoDirection): void {
  if (value.length > MAX_PLAINTEXT_BYTES) throw new Error("O conteúdo excede o limite criptográfico.");
  validateContext(context, direction);
}

function validateContext(context: string, direction: CryptoDirection): void {
  if (!/^[A-Za-z0-9._/:?-]{1,240}$/u.test(context) || !["c2s", "s2c", "rest", "file"].includes(direction)) {
    throw new Error("Envelope criptográfico inválido.");
  }
}

export function plaintextToString(value: Uint8Array): string {
  return decoder.decode(value);
}

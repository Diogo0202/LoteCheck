import assert from "node:assert/strict";
import { test } from "node:test";
import {
  decryptEccPayload,
  decryptRsaPayload,
  encryptEccPayload,
  encryptRsaPayload,
  generateEccRecipientKeyPair,
  generateRsaRecipientKeyPair,
} from "./crypto.ts";

const RSA_SUITE = "RSA-OAEP-256-A256GCM";
const ECC_SUITE = "ECDH-P256-HKDF-SHA256-A256GCM";

test("RSA protege o conteúdo da planilha e faz round-trip", async () => {
  const recipient = await generateRsaRecipientKeyPair();
  const plaintext = new TextEncoder().encode("Matrícula 123 · motivo da pausa");

  const envelope = await encryptRsaPayload(plaintext, recipient.publicKey, recipient.kid, "response:GET:/api/lotes/1/export.xlsx");
  const decrypted = await decryptRsaPayload(envelope, recipient.privateKey, "response:GET:/api/lotes/1/export.xlsx");

  assert.equal(envelope.suite, RSA_SUITE);
  assert.notDeepEqual(new Uint8Array(envelope.ciphertext), plaintext);
  assert.deepEqual(new Uint8Array(decrypted), plaintext);
});

test("RSA rejeita ciphertext adulterado", async () => {
  const recipient = await generateRsaRecipientKeyPair();
  const envelope = await encryptRsaPayload("planilha", recipient.publicKey, recipient.kid, "file:xlsx");
  envelope.ciphertext = envelope.ciphertext.slice(0, -2) + (envelope.ciphertext.endsWith("AA") ? "BB" : "AA");

  await assert.rejects(decryptRsaPayload(envelope, recipient.privateKey, "file:xlsx"));
});

test("ECC faz round-trip e vincula contexto e direção", async () => {
  const recipient = await generateEccRecipientKeyPair();
  const envelope = await encryptEccPayload('{"ok":true}', recipient.publicKey, recipient.kid, "response:GET:/api/me", "s2c");

  const decrypted = await decryptEccPayload(envelope, recipient.privateKey, "response:GET:/api/me", "s2c");

  assert.equal(envelope.suite, ECC_SUITE);
  assert.equal(new TextDecoder().decode(decrypted), '{"ok":true}');
  await assert.rejects(decryptEccPayload(envelope, recipient.privateKey, "response:GET:/api/me", "c2s"));
});

test("mesmo plaintext produz chave efêmera, salt, IV e ciphertext diferentes", async () => {
  const recipient = await generateEccRecipientKeyPair();
  const first = await encryptEccPayload("segredo", recipient.publicKey, recipient.kid, "rest:teste", "rest");
  const second = await encryptEccPayload("segredo", recipient.publicKey, recipient.kid, "rest:teste", "rest");

  assert.notEqual(first.epk, second.epk);
  assert.notEqual(first.salt, second.salt);
  assert.notEqual(first.iv, second.iv);
  assert.notEqual(first.ciphertext, second.ciphertext);
});

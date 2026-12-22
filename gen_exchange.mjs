import { createHash, generateKeyPairSync, randomBytes } from "node:crypto";
import { existsSync, mkdirSync, readFileSync, renameSync, writeFileSync } from "node:fs";
import { dirname, join, resolve } from "node:path";
import { fileURLToPath } from "node:url";

const root = dirname(fileURLToPath(import.meta.url));
const cryptoDirectory = join(root, "storage", "crypto");
const keyringPath = join(cryptoDirectory, "keyring.json");
const environmentPath = join(root, ".env");
const rotate = process.argv.includes("--rotate");
const purposes = {
  "rsa-xlsx": { type: "rsa", passphrase: "CRYPTO_RSA_XLSX_PASSPHRASE" },
  "ecc-json": { type: "ec", passphrase: "CRYPTO_ECC_JSON_PASSPHRASE" },
  "ecc-rest": { type: "ec", passphrase: "CRYPTO_ECC_REST_PASSPHRASE" },
  "ecc-backup": { type: "ec", passphrase: "CRYPTO_ECC_BACKUP_PASSPHRASE" },
};

mkdirSync(join(cryptoDirectory, "private"), { recursive: true, mode: 0o700 });
mkdirSync(join(cryptoDirectory, "public"), { recursive: true, mode: 0o700 });
const environment = readEnvironment();
const passphrases = {};
for (const [purpose, settings] of Object.entries(purposes)) {
  passphrases[purpose] = environment[settings.passphrase] || randomBytes(32).toString("base64");
  environment[settings.passphrase] = passphrases[purpose];
}
environment.CRYPTO_KEYRING_PATH = "/var/www/crypto/keyring.json";
environment.CRYPTO_MAX_PLAINTEXT_BYTES ||= "16777216";
environment.CRYPTO_API_REQUIRED ||= "false";
environment.CRYPTO_LOOKUP_HMAC_KEY ||= randomBytes(32).toString("base64");

const keyring = existsSync(keyringPath)
  ? JSON.parse(readFileSync(keyringPath, "utf8"))
  : { version: 1, purposes: {} };
if (keyring.version !== 1 || typeof keyring.purposes !== "object") {
  throw new Error("O chaveiro existente é inválido; nenhuma chave foi alterada.");
}

const currentKids = {};
for (const [purpose, settings] of Object.entries(purposes)) {
  const existing = keyring.purposes[purpose];
  if (existing?.current && !rotate) {
    currentKids[purpose] = existing.current;
    continue;
  }

  const kid = `${purpose}-${randomBytes(8).toString("hex")}`;
  const pair = settings.type === "rsa"
    ? generateKeyPairSync("rsa", {
      modulusLength: 3072,
      publicExponent: 0x10001,
      publicKeyEncoding: { type: "spki", format: "pem" },
      privateKeyEncoding: { type: "pkcs8", format: "pem", cipher: "aes-256-cbc", passphrase: passphrases[purpose] },
    })
    : generateKeyPairSync("ec", {
      namedCurve: "prime256v1",
      publicKeyEncoding: { type: "spki", format: "pem" },
      privateKeyEncoding: { type: "pkcs8", format: "pem", cipher: "aes-256-cbc", passphrase: passphrases[purpose] },
    });
  const publicPath = join("public", `${kid}.pem`);
  const privatePath = join("private", `${kid}.pem`);
  writeAtomic(join(cryptoDirectory, publicPath), pair.publicKey, 0o644);
  writeAtomic(join(cryptoDirectory, privatePath), pair.privateKey, 0o600);

  const keys = { ...(existing?.keys || {}) };
  keys[kid] = {
    type: settings.type,
    public: publicPath.split("\\").join("/"),
    private: privatePath.split("\\").join("/"),
    sha256: createHash("sha256").update(pair.publicKey).digest("hex"),
  };
  keyring.purposes[purpose] = { type: settings.type, current: kid, keys };
  currentKids[purpose] = kid;
}

writeAtomic(keyringPath, `${JSON.stringify(keyring, null, 2)}\n`, 0o600);
writeFileSync(environmentPath, serializeEnvironment(environment), { mode: 0o600 });
console.log(`Chaveiro atualizado em ${resolve(keyringPath)}`);
for (const [purpose, kid] of Object.entries(currentKids)) console.log(`${purpose}: ${kid}`);
console.log("Chaves privadas cifradas com AES-256-CBC; nenhum segredo foi exibido.");

function readEnvironment() {
  if (!existsSync(environmentPath)) throw new Error("Crie o arquivo .env a partir de .env.example antes de gerar as chaves.");
  const values = {};
  for (const line of readFileSync(environmentPath, "utf8").split(/\r?\n/u)) {
    const match = /^([A-Z][A-Z0-9_]*)=(.*)$/u.exec(line);
    if (match) values[match[1]] = match[2];
  }
  return values;
}

function serializeEnvironment(values) {
  const original = readFileSync(environmentPath, "utf8").split(/\r?\n/u);
  const written = new Set();
  const lines = original.map((line) => {
    const match = /^([A-Z][A-Z0-9_]*)=(.*)$/u.exec(line);
    if (!match || values[match[1]] === undefined) return line;
    written.add(match[1]);
    return `${match[1]}=${values[match[1]]}`;
  });
  for (const [name, value] of Object.entries(values)) {
    if (!written.has(name)) lines.push(`${name}=${value}`);
  }
  return `${lines.join("\n").replace(/\n+$/u, "")}\n`;
}

function writeAtomic(path, content, mode) {
  const temporary = `${path}.${randomBytes(6).toString("hex")}.tmp`;
  writeFileSync(temporary, content, { mode, flag: "wx" });
  renameSync(temporary, path);
}

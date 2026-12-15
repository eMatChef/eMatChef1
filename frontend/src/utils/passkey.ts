/**
 * WebAuthn im Browser: Optionen des Backends (JSON, base64url) in navigator.credentials umsetzen und das
 * Ergebnis wieder als JSON zurückgeben. Ohne Zusatzbibliothek.
 */

export type PasskeyCredentialJson = Record<string, unknown>
type JsonOptions = Record<string, unknown>

export function passkeysSupported(): boolean {
  return typeof window !== 'undefined' && typeof window.PublicKeyCredential === 'function' && !!navigator.credentials
}

function toBuffer(value: string): ArrayBuffer {
  const base64 = value.replace(/-/g, '+').replace(/_/g, '/').padEnd(Math.ceil(value.length / 4) * 4, '=')
  const binary = atob(base64)
  const bytes = new Uint8Array(binary.length)
  for (let i = 0; i < binary.length; i++) bytes[i] = binary.charCodeAt(i)
  return bytes.buffer
}

function toBase64Url(buffer: ArrayBuffer | null | undefined): string | undefined {
  if (!buffer) return undefined
  let binary = ''
  for (const byte of new Uint8Array(buffer)) binary += String.fromCharCode(byte)
  return btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '')
}

function descriptors(list: unknown): PublicKeyCredentialDescriptor[] | undefined {
  if (!Array.isArray(list)) return undefined
  return list.map((d: { id: string; type: 'public-key'; transports?: AuthenticatorTransport[] }) => ({
    ...d,
    id: toBuffer(d.id),
  }))
}

function serialize(credential: PublicKeyCredential): PasskeyCredentialJson {
  const response = credential.response as AuthenticatorAttestationResponse & AuthenticatorAssertionResponse
  const id = toBase64Url(credential.rawId)
  return {
    id,
    rawId: id,
    type: credential.type,
    response: {
      clientDataJSON: toBase64Url(response.clientDataJSON),
      attestationObject: toBase64Url(response.attestationObject),
      transports: typeof response.getTransports === 'function' ? response.getTransports() : undefined,
      authenticatorData: toBase64Url(response.authenticatorData),
      signature: toBase64Url(response.signature),
      userHandle: toBase64Url(response.userHandle),
    },
  }
}

/** Passkey anlegen (Profil). */
export async function createPasskey(options: JsonOptions): Promise<PasskeyCredentialJson> {
  const user = options.user as { id: string; name: string; displayName: string }
  const publicKey = {
    ...options,
    challenge: toBuffer(options.challenge as string),
    user: { ...user, id: toBuffer(user.id) },
    excludeCredentials: descriptors(options.excludeCredentials),
  } as PublicKeyCredentialCreationOptions
  const credential = (await navigator.credentials.create({ publicKey })) as PublicKeyCredential | null
  if (!credential) throw new Error('passkey_cancelled')
  return serialize(credential)
}

/** Mit Passkey bestätigen (Login oder Step-up). */
export async function getPasskeyAssertion(options: JsonOptions): Promise<PasskeyCredentialJson> {
  const publicKey = {
    ...options,
    challenge: toBuffer(options.challenge as string),
    allowCredentials: descriptors(options.allowCredentials),
  } as PublicKeyCredentialRequestOptions
  const credential = (await navigator.credentials.get({ publicKey })) as PublicKeyCredential | null
  if (!credential) throw new Error('passkey_cancelled')
  return serialize(credential)
}

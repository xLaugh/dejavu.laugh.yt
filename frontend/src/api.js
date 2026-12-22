export async function api(method, path, body) {
  const res = await fetch('/api' + path, {
    method,
    headers: { 'Content-Type': 'application/json' },
    body: method === 'GET' ? undefined : JSON.stringify(body ?? {}),
  })
  const data = await res.json().catch(() => null)
  if (!res.ok || data === null) throw new Error(data?.error || 'Le serveur ne répond pas correctement.')
  return data
}

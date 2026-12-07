async function api(action, params = {}, body = null) {
  const url = 'api/index.php?' + new URLSearchParams({ action, ...params });
  const isFD = body instanceof FormData;
  const r = await fetch(url, body ? { method: 'POST', body: isFD ? body : JSON.stringify(body), headers: isFD ? {} : { 'Content-Type': 'application/json' } } : {});
  const d = await r.json();
  if (!r.ok) throw new Error(d.error || 'Error');
  return d;
}

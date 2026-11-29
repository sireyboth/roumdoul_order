import "server-only";

export const API_URL = (process.env.API_URL ?? "http://127.0.0.1:8000").replace(/\/$/, "");

/** Response headers passed back as they are (Excel downloads keep their type and file name). */
const PASS_HEADERS = ["content-type", "content-disposition"];

/**
 * Forwards a request to Laravel and passes the answer straight back.
 * `body` is JSON text, or the raw bytes of a file upload with its own `contentType`.
 */
export async function forward(path: string, init: { method: string; body?: string | ArrayBuffer | null; contentType?: string | null; auth?: string | null }) {
  try {
    const res = await fetch(`${API_URL}${path}`, {
      method: init.method,
      cache: "no-store",
      headers: {
        Accept: "application/json",
        ...(init.body ? { "Content-Type": init.contentType ?? "application/json" } : {}),
        ...(init.auth ? { Authorization: init.auth } : {}),
      },
      body: init.body ?? undefined,
    });

    const headers = new Headers({ "Cache-Control": "no-store" });
    for (const name of PASS_HEADERS) {
      const value = res.headers.get(name);
      if (value) headers.set(name, value);
    }
    if (!headers.has("content-type")) headers.set("content-type", "application/json");

    return new Response(await res.arrayBuffer(), { status: res.status, headers });
  } catch {
    return Response.json({ message: "Can't reach the server. Please try again." }, { status: 503 });
  }
}

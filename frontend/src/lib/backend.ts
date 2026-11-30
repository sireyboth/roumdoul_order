import "server-only";

export const API_URL = (process.env.API_URL ?? "http://127.0.0.1:8000").replace(/\/$/, "");

/** Response headers passed back as they are (Excel downloads keep their type and file name). */
const PASS_HEADERS = ["content-type", "content-disposition"];

/**
 * The visitor's IP, for Laravel's per-IP rate limits and the security log.
 * Every customer and owner reaches Laravel through this one server, so without
 * this they would all share a single bucket and trip each other's limits.
 *
 * We take the LAST entry of `x-forwarded-for`: the one added by the hosting load
 * balancer in front of this server. Earlier entries are whatever the visitor sent,
 * so they can be faked. (Sign-in also has a per-account limit that ignores the IP,
 * so a faked address never allows endless password guessing: SignInLimit.)
 */
export function clientIp(req: Request): string | null {
  const forwarded = req.headers.get("x-forwarded-for");
  if (forwarded) return forwarded.split(",").pop()?.trim() || null;
  return req.headers.get("x-real-ip");
}

/** Who is asking: real IP and device, passed to Laravel for limits, the security log and the audit log. */
export function visitor(req: Request): { clientIp: string | null; userAgent: string | null } {
  return { clientIp: clientIp(req), userAgent: req.headers.get("user-agent") };
}

/**
 * Forwards a request to Laravel and passes the answer straight back.
 * `body` is JSON text, or the raw bytes of a file upload with its own `contentType`.
 */
export async function forward(path: string, init: { method: string; body?: string | ArrayBuffer | null; contentType?: string | null; auth?: string | null; clientIp?: string | null; userAgent?: string | null }) {
  try {
    const res = await fetch(`${API_URL}${path}`, {
      method: init.method,
      cache: "no-store",
      headers: {
        Accept: "application/json",
        ...(init.body ? { "Content-Type": init.contentType ?? "application/json" } : {}),
        ...(init.auth ? { Authorization: init.auth } : {}),
        ...(init.clientIp ? { "X-Forwarded-For": init.clientIp } : {}),
        ...(init.userAgent ? { "User-Agent": init.userAgent.slice(0, 255) } : {}),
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

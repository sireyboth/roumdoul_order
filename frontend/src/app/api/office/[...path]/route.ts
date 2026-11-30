import { clientIp, forward } from "@/lib/backend";

/** Back office calls, forwarded to Laravel with the owner's sign-in token. */
async function handle(req: Request, ctx: RouteContext<"/api/office/[...path]">) {
  const { path } = await ctx.params;

  if (path.some((part) => !/^[A-Za-z0-9\-_]+$/.test(part))) {
    return Response.json({ message: "Not found" }, { status: 404 });
  }

  const query = new URL(req.url).search;
  const contentType = req.headers.get("content-type");
  const hasBody = req.method === "POST" || req.method === "PUT" || req.method === "DELETE";
  // Pictures and spreadsheets go through as bytes with their multipart boundary.
  const isUpload = Boolean(contentType?.startsWith("multipart/form-data"));
  const body = !hasBody ? null : isUpload ? await req.arrayBuffer() : await req.text();

  return forward(`/api/office/${path.join("/")}${query}`, {
    method: req.method,
    body: body && (typeof body === "string" ? body.length > 0 : body.byteLength > 0) ? body : null,
    contentType: isUpload ? contentType : null,
    auth: req.headers.get("authorization"),
    clientIp: clientIp(req),
  });
}

export const GET = handle;
export const POST = handle;
export const PUT = handle;
export const DELETE = handle;

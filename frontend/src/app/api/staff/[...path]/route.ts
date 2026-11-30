import { clientIp, forward } from "@/lib/backend";

/** Staff screen calls, forwarded with the staff member's sign-in token. */
async function handle(req: Request, ctx: RouteContext<"/api/staff/[...path]">) {
  const { path } = await ctx.params;

  if (path.some((part) => !/^[A-Za-z0-9\-_]+$/.test(part))) {
    return Response.json({ message: "Not found" }, { status: 404 });
  }

  const query = new URL(req.url).search;
  const contentType = req.headers.get("content-type");
  const hasBody = req.method === "POST" || req.method === "PUT";
  // File uploads (Excel import) go through as bytes with their multipart boundary.
  const isUpload = Boolean(contentType?.startsWith("multipart/form-data"));
  const body = !hasBody ? null : isUpload ? await req.arrayBuffer() : await req.text();

  return forward(`/api/staff/${path.join("/")}${query}`, {
    method: req.method,
    body,
    contentType: isUpload ? contentType : null,
    auth: req.headers.get("authorization"),
    clientIp: clientIp(req),
  });
}

export const GET = handle;
export const POST = handle;
export const PUT = handle;

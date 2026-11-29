/**
 * Cuts typed text to `max` characters without splitting an emoji. A plain `.slice()` counts
 * UTF-16 halves: it could keep half of an emoji, the request JSON then broke, and the customer
 * got "The idempotency key field is required." instead of their order. The server's `max:`
 * rule counts whole characters the same way.
 */
export function cutText(text: string, max: number): string {
  const chars = Array.from(text);
  return chars.length > max ? chars.slice(0, max).join("") : text;
}

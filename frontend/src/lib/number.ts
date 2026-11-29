/**
 * Reads a number the way people type it here, for every money and stock field.
 *
 * Commas are read one way everywhere (a mixed rule once saved "1,000 g" as 1 g
 * and "5,5" dollars as $55):
 *   "1,000" / "10,000.5"  → thousands separator  → 1000 / 10000.5
 *   "1,5" / "2,25"        → decimal comma         → 1.5 / 2.25
 *   "1,2,3", "1e3", "abc" → not a number          → null
 * Spaces, "$" and "៛" are ignored.
 */
export function readNumber(typed: string): number | null {
  let text = typed.replace(/[\s$៛]/g, "");
  if (text.includes(",")) {
    if (text.includes(".") || /^-?\d{1,3}(,\d{3})+$/.test(text)) {
      if (!/^-?\d{1,3}(,\d{3})+(\.\d+)?$/.test(text)) return null; // commas in odd places
      text = text.replace(/,/g, "");
    } else if (/^-?\d+,\d{1,2}$/.test(text)) {
      text = text.replace(",", ".");
    } else {
      return null;
    }
  }
  // Plain digits with an optional decimal part only (no "1e3", no "0x10").
  if (!/^-?(\d+(\.\d*)?|\.\d+)$/.test(text)) return null;
  const value = Number(text);
  return Number.isFinite(value) ? value : null;
}

/**
 * The typed number as plain "1500" / "1.5" text for the server. Unreadable text
 * is sent as typed, so the server answers with its own plain message.
 */
export function cleanNumber(typed: string): string {
  const value = readNumber(typed);
  return value === null ? typed.trim() : String(value);
}

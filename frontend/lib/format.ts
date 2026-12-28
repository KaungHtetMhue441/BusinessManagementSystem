/** Formats a decimal string from the API without converting it to a floating-point number. */
export function money(value: string | number): string {
  const str = String(value);
  const [whole, decimals = ""] = str.replace("-", "").split(".");
  const cents = decimals.replace(/0+$/, "").padEnd(2, "0");

  return `${str.startsWith("-") ? "-" : ""}RM ${whole.replace(/\B(?=(\d{3})+(?!\d))/g, ",")}.${cents}`;
}

const dateTimeFormat = new Intl.DateTimeFormat("en-MY", { dateStyle: "medium", timeStyle: "short", timeZone: "Asia/Kuala_Lumpur" });

export function dateTime(value: string): string {
  return dateTimeFormat.format(new Date(value));
}

/** "24.000" becomes "24" and "1.500" becomes "1.5". */
export function quantity(value: string | number): string {
  const str = String(value);
  return str.includes(".") ? str.replace(/.?0+$/, "") : str;
}

/* Previews on screen use whole cents so they match the server's decimal maths. The server's figures are final. */
function scaled(value: string, places: number): bigint {
  const match = value.trim().match(/^(-?)(\d*)(?:\.(\d*))?$/);

  if (!match) {
    return 0n;
  }

  const [, sign, whole, decimals = ""] = match;
  const digits = BigInt((whole || "0") + decimals.slice(0, places).padEnd(places, "0"));

  return sign ? -digits : digits;
}

export function toCents(value: string): bigint {
  return scaled(value, 2);
}

export function fromCents(cents: bigint): string {
  const digits = String(cents < 0n ? -cents : cents).padStart(3, "0");

  return `${cents < 0n ? "-" : ""}${digits.slice(0, -2)}.${digits.slice(-2)}`;
}

/** Cents multiplied by a quantity with up to 3 decimals, rounded half up. */
export function multiplyCents(cents: bigint, quantity: string): bigint {
  return (cents * scaled(quantity, 3) + 500n) / 1000n;
}

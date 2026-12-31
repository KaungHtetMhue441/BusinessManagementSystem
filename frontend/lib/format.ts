/** Formats a decimal string from the API without converting it to a floating-point number. */
export function money(value: string | number): string {
  const rounded = roundDecimal(String(value), 2);
  const str = rounded;
  const [whole, decimals = "00"] = str.replace("-", "").split(".");
  const cents = decimals.padEnd(2, "0").slice(0, 2);

  return `${str.startsWith("-") ? "-" : ""}RM ${whole.replace(/\B(?=(\d{3})+(?!\d))/g, ",")}.${cents}`;
}

const dateTimeFormat = new Intl.DateTimeFormat("en-MY", { dateStyle: "medium", timeStyle: "short", timeZone: "Asia/Kuala_Lumpur" });

export function dateTime(value: string): string {
  return dateTimeFormat.format(new Date(value));
}

/** "24.000" becomes "24" and "1.500" becomes "1.5". */
export function quantity(value: string | number): string {
  const str = String(value).trim();

  if (!str.includes(".")) {
    return str;
  }

  return str.replace(/(\.\d*?)0+$/, "$1").replace(/\.$/, "");
}

export function addQuantity(left: string, right: string): string {
  return fromScaled(scaled(left, 3) + scaled(right, 3), 3);
}

export function subtractQuantity(left: string, right: string): string {
  return fromScaled(scaled(left, 3) - scaled(right, 3), 3);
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

function fromScaled(value: bigint, places: number): string {
  const digits = String(value < 0n ? -value : value).padStart(places + 1, "0");

  return quantity(`${value < 0n ? "-" : ""}${digits.slice(0, -places)}.${digits.slice(-places)}`);
}

function roundDecimal(value: string, places: number): string {
  const match = value.trim().match(/^(-?)(\d*)(?:\.(\d*))?$/);

  if (!match) {
    return value;
  }

  const [, sign, whole, decimals = ""] = match;
  const head = decimals.slice(0, places).padEnd(places, "0");
  const next = decimals[places] ?? "0";
  let digits = BigInt((whole || "0") + head);

  if (next >= "5") {
    digits += 1n;
  }

  const text = digits.toString().padStart(places + 1, "0");

  return `${sign}${text.slice(0, -places) || "0"}.${text.slice(-places)}`;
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

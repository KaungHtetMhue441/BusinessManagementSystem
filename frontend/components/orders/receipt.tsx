import { dateTime, money, quantity } from "@/lib/format";
import type { Order } from "@/types/order";

export function Receipt({ order }: { order: Order }) {
  const totals = [
    ["Subtotal", order.subtotal],
    ["Discount", order.discount],
    ["Tax", order.tax],
    ["Total", order.total],
    ["Paid", order.paid_amount],
    ["Credit", order.credit_amount],
  ];

  return (
    <div className="max-w-md rounded-xl border p-5 text-sm print:border-0 print:p-0">
      <p className="font-semibold">{order.number}</p>
      <p className="text-muted-foreground">
        {dateTime(order.created_at)} · {order.created_by}
      </p>
      {order.customer && <p>Customer: {order.customer}</p>}
      {order.table_label && <p>Table: {order.table_label}</p>}
      <ul className="my-3 border-y py-2">
        {order.items?.map((item, index) => (
          <li key={index} className="flex justify-between gap-3 py-0.5">
            <span>
              {item.description} · {quantity(item.quantity)} {item.unit} × {money(item.unit_price)}
            </span>
            <span className="whitespace-nowrap">{money(item.line_total)}</span>
          </li>
        ))}
      </ul>
      <dl>
        {totals.map(([label, value]) => (
          <div key={label} className={label === "Total" ? "flex justify-between text-base font-semibold" : "flex justify-between"}>
            <dt>{label}</dt>
            <dd>{money(value)}</dd>
          </div>
        ))}
      </dl>
      {order.payments && order.payments.length > 0 && (
        <ul className="mt-3 border-t pt-2 text-muted-foreground">
          {order.payments.map((payment) => (
            <li key={payment.id} className="flex justify-between">
              <span>
                {payment.direction === "out" ? "Refund" : "Paid"} · {payment.method} · {payment.number}
              </span>
              <span>{money(payment.amount)}</span>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}

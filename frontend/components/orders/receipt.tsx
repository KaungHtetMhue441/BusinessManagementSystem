import { dateTime, money, quantity } from "@/lib/format";
import { useLanguage } from "@/components/language-provider";
import type { Order } from "@/types/order";

export function Receipt({ order }: { order: Order }) {
  const { t } = useLanguage();
  const totals = [
    [t("Subtotal"), order.subtotal],
    [t("Discount"), order.discount],
    [t("Tax"), order.tax],
    [t("Total"), order.total],
    [t("Paid"), order.paid_amount],
    [t("Credit"), order.credit_amount],
  ];

  return (
    <div className="max-w-md rounded-xl border p-5 text-sm print:border-0 print:p-0">
      <p className="font-semibold">{order.number}</p>
      <p className="text-muted-foreground">
        {dateTime(order.created_at)} · {order.created_by}
      </p>
      {order.customer && <p>{t("Customer")}: {order.customer}</p>}
      {order.table_label && <p>{t("Table")}: {order.table_label}</p>}
      <ul className="my-3 border-y py-2">
        {order.items?.filter((item) => !item.voided).map((item, index) => (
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
                {t(payment.direction === "out" ? "Refund" : "Paid")} · {t(payment.method)} · {payment.number}
              </span>
              <span>{money(payment.amount)}</span>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}

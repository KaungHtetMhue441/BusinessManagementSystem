"use client";

import { useState } from "react";
import { useLanguage } from "@/components/language-provider";
import { ActionForm } from "@/components/ui/action-form";
import { Button } from "@/components/ui/button";
import { Field } from "@/components/ui/field";
import { Modal } from "@/components/ui/modal";
import { api } from "@/lib/api";
import type { Supplier } from "@/types/inventory";

interface Props {
  suppliers: Supplier[];
  onSaved: () => void;
  onClose: () => void;
}

export function SupplierManager({ suppliers, onSaved, onClose }: Props) {
  const [editing, setEditing] = useState<Supplier | null>(null);
  const { t } = useLanguage();

  return (
    <Modal title={editing ? `Edit ${editing.name}` : "Edit suppliers"} onClose={onClose}>
      {editing ? (
        <ActionForm
          submitLabel="Save supplier"
          onSubmit={async (form) => {
            await api(`/suppliers/${editing.id}`, { method: "PUT", body: { name: form.get("name"), phone: form.get("phone") || null, address: form.get("address") || null } });
            onSaved();
            setEditing(null);
          }}
        >
          <Field label="Name" name="name" defaultValue={editing.name} required />
          <Field label="Phone" name="phone" type="tel" defaultValue={editing.phone ?? ""} />
          <Field label="Address" name="address" defaultValue={editing.address ?? ""} />
          <Button type="button" variant="outline" className="self-start" onClick={() => setEditing(null)}>
            Back
          </Button>
        </ActionForm>
      ) : (
        <ul className="text-sm">
          {suppliers.map((supplier) => (
            <li key={supplier.id} className="flex items-center justify-between gap-2 border-b py-2">
              <span>
                {supplier.name} <span className="text-muted-foreground">{supplier.phone}</span>
              </span>
              <Button variant="outline" onClick={() => setEditing(supplier)}>
                {t("Edit")}
              </Button>
            </li>
          ))}
          {suppliers.length === 0 && <li className="text-muted-foreground">{t("No suppliers yet.")}</li>}
        </ul>
      )}
    </Modal>
  );
}

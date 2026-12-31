"use client";

import { useState } from "react";
import { useLanguage } from "@/components/language-provider";
import { ActionForm } from "@/components/ui/action-form";
import { Button } from "@/components/ui/button";
import { Field } from "@/components/ui/field";
import { Modal } from "@/components/ui/modal";
import { SelectField } from "@/components/ui/select-field";
import { api } from "@/lib/api";
import type { Category } from "@/types/inventory";

interface Props {
  categories: Category[];
  onSaved: () => void;
  onClose: () => void;
}

export function CategoryManager({ categories, onSaved, onClose }: Props) {
  const [editing, setEditing] = useState<Category | null>(null);
  const { t } = useLanguage();

  return (
    <Modal title={editing ? `Edit ${editing.name}` : "Edit categories"} onClose={onClose}>
      {editing ? (
        <ActionForm
          submitLabel="Save category"
          onSubmit={async (form) => {
            await api(`/categories/${editing.id}`, { method: "PUT", body: { name: form.get("name"), business_area: form.get("business_area") } });
            onSaved();
            setEditing(null);
          }}
        >
          <Field label="Name" name="name" defaultValue={editing.name} required />
          <SelectField label="Business" name="business_area" defaultValue={editing.business_area}>
            <option value="shared">Shared</option>
            <option value="restaurant">Restaurant</option>
            <option value="ktv">KTV</option>
            <option value="grocery">Grocery</option>
          </SelectField>
          <Button type="button" variant="outline" className="self-start" onClick={() => setEditing(null)}>
            Back
          </Button>
        </ActionForm>
      ) : (
        <ul className="text-sm">
          {categories.map((category) => (
            <li key={category.id} className="flex items-center justify-between gap-2 border-b py-2">
              <span>
                {category.name} <span className="text-muted-foreground">({category.business_area})</span>
              </span>
              <Button variant="outline" onClick={() => setEditing(category)}>
                {t("Edit")}
              </Button>
            </li>
          ))}
          {categories.length === 0 && <li className="text-muted-foreground">{t("No categories yet.")}</li>}
        </ul>
      )}
    </Modal>
  );
}

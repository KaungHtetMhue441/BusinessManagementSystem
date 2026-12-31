import { useAuth } from "@/components/auth-provider";
import { useLanguage } from "@/components/language-provider";
import type { Role } from "@/types/auth";

export function RoleCheckboxes({ roles, selected = [] }: { roles: Role[]; selected?: string[] }) {
  const { session } = useAuth();
  const { t } = useLanguage();
  const isSuperAdmin = session.status === "authenticated" && session.user.roles.includes("SUPER_ADMIN");

  return (
    <fieldset className="flex flex-col gap-1">
      <legend className="mb-1 text-sm font-medium">{t("Roles")}</legend>
      {roles.map((role) => (
        <label key={role.id} className="flex items-center gap-2 text-sm">
          <input
            type="checkbox"
            name="roles"
            value={role.name}
            defaultChecked={selected.includes(role.name)}
            disabled={role.name === "SUPER_ADMIN" && !isSuperAdmin}
          />
          {t(role.name)}
        </label>
      ))}
    </fieldset>
  );
}

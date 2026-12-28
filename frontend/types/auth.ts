export interface Role {
  id: number;
  name: string;
  is_system: boolean;
  users_count: number;
  permissions: string[];
}

export interface User {
  id: number;
  name: string;
  email: string;
  status: "active" | "inactive" | "suspended";
  last_login_at: string | null;
  roles: string[];
}

export interface AuthUser extends User {
  permissions: string[];
}

export interface ApiResource<T> {
  data: T;
}

export interface Paginated<T> extends ApiResource<T[]> {
  meta: { current_page: number; last_page: number; total: number };
}

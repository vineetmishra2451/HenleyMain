/**
 * Henley Botanical Reserve — Customer Auth & Account Session Service
 * Backed by live Laravel PostgreSQL API (/api/auth/* & /api/account/*).
 */

import { API_BASE_URL, apiFetch, getAuthToken, setAuthToken } from "./apiClient";

export function buildAuthenticatedBillingUrl(path: string): string {
  const token = getAuthToken();
  const base = path.startsWith("http")
    ? path
    : `${API_BASE_URL}${path.startsWith("/") ? path : `/${path}`}`;
  if (!token) return base;
  const sep = base.includes("?") ? "&" : "?";
  return `${base}${sep}token=${encodeURIComponent(token)}`;
}

export interface AuthUser {
  id: string;
  name: string;
  email: string;
  phone: string;
  tier: string;
  memberSince: string;
  walletBalance: number;
  rewardPointsBalance?: number;
  rewardValueInr?: number;
  referralCode: string;
  emailVerified?: boolean;
}

export interface DashboardInvoice {
  id: number;
  invoiceNumber: string;
  invoiceType: string;
  status: string;
  sellerName: string;
  issuedAt: string;
  taxAmount: number;
  grandTotal: number;
  pdfPath: string;
  printPath: string;
}

export interface DashboardCreditNote {
  id: number;
  creditNoteNumber: string;
  reasonLabel: string;
  issuedAt: string;
  totalAmount: number;
  pdfPath: string;
  printPath: string;
}

export interface DashboardOrder {
  id: number;
  orderNumber: string;
  status: string;
  statusLabel: string;
  paymentStatus: string;
  paymentStatusLabel: string;
  paymentGateway: string | null;
  paymentMethod: string | null;
  isB2b?: boolean;
  buyerBusinessName?: string | null;
  buyerGstin?: string | null;
  subtotal: number;
  discountAmount: number;
  shippingAmount: number;
  taxAmount: number;
  grandTotal: number;
  placedAt: string;
  shippingAddress: Record<string, string>;
  trackingNumber: string | null;
  courierName: string | null;
  items: {
    name: string;
    variant: string;
    quantity: number;
    unitPrice: number;
    lineTotal: number;
  }[];
  invoices?: DashboardInvoice[];
  creditNotes?: DashboardCreditNote[];
}

export interface DashboardAddress {
  id: number;
  recipientName: string;
  phone: string;
  line1: string;
  line2: string | null;
  city: string;
  state: string;
  pincode: string;
  isDefault: boolean;
}

export interface DashboardWalletTransaction {
  id: string;
  type: "credit" | "debit";
  amount: number;
  balanceAfter: number;
  description: string;
  date: string;
}

export interface AccountDashboardData {
  user: AuthUser;
  metrics: {
    walletBalance: number;
    rewardPointsBalance?: number;
    rewardValueInr?: number;
    activeOrdersCount: number;
    totalOrdersCount: number;
    referralEarnings: number;
    referralCount: number;
  };
  orders: DashboardOrder[];
  addresses: DashboardAddress[];
  walletTransactions: DashboardWalletTransaction[];
}

const AUTH_USER_KEY = "henley_auth_user";

function persistSession(user: AuthUser, token?: string): AuthUser {
  if (typeof window !== "undefined") {
    if (token) setAuthToken(token);
    localStorage.setItem(AUTH_USER_KEY, JSON.stringify(user));
    window.dispatchEvent(new CustomEvent("henley-auth-changed", { detail: user }));
  }
  return user;
}

/**
 * Get current authenticated user from localStorage (only when a real token exists).
 */
export function getAuthenticatedUser(): AuthUser | null {
  if (typeof window === "undefined") return null;
  try {
    const token = getAuthToken();
    const raw = localStorage.getItem(AUTH_USER_KEY);
    if (!token || !raw) return null;
    const parsed = JSON.parse(raw) as AuthUser;
    if (!parsed || !parsed.id || parsed.id === "usr-8819") {
      // Purge any legacy demo session left over in browser storage
      localStorage.removeItem(AUTH_USER_KEY);
      setAuthToken(null);
      return null;
    }
    return parsed;
  } catch {
    return null;
  }
}

export async function loginWithEmail(email: string, password: string): Promise<AuthUser> {
  const res = await apiFetch<{ success: boolean; token: string; user: AuthUser }>(
    "/api/auth/login",
    {
      method: "POST",
      body: JSON.stringify({ email, password }),
    }
  );
  return persistSession(res.user, res.token);
}

export async function registerWithEmail(payload: {
  name: string;
  email: string;
  password: string;
  phone?: string;
}): Promise<AuthUser> {
  const res = await apiFetch<{ success: boolean; token: string; user: AuthUser }>(
    "/api/auth/register",
    {
      method: "POST",
      body: JSON.stringify(payload),
    }
  );
  return persistSession(res.user, res.token);
}

export async function sendWhatsappOtp(
  phone: string,
  mode: "login" | "register",
  name?: string
): Promise<{ success: boolean; message: string; dev_otp_preview?: string }> {
  return apiFetch("/api/auth/otp/send", {
    method: "POST",
    body: JSON.stringify({ phone, mode, name }),
  });
}

export async function verifyWhatsappOtp(
  phone: string,
  code: string,
  name?: string
): Promise<AuthUser> {
  const res = await apiFetch<{ success: boolean; token: string; user: AuthUser }>(
    "/api/auth/otp/verify",
    {
      method: "POST",
      body: JSON.stringify({ phone, code, name }),
    }
  );
  return persistSession(res.user, res.token);
}

export async function fetchCurrentUser(): Promise<AuthUser | null> {
  if (!getAuthToken()) return null;
  try {
    const res = await apiFetch<{ success: boolean; user: AuthUser }>("/api/auth/me");
    return persistSession(res.user);
  } catch {
    clearLocalSession();
    return null;
  }
}

export async function updateUserProfile(payload: {
  name: string;
  phone: string;
}): Promise<AuthUser> {
  const res = await apiFetch<{ success: boolean; user: AuthUser }>("/api/auth/me", {
    method: "PATCH",
    body: JSON.stringify(payload),
  });
  return persistSession(res.user);
}

export async function fetchAccountDashboard(): Promise<AccountDashboardData> {
  const res = await apiFetch<{ success: boolean } & AccountDashboardData>(
    "/api/account/dashboard"
  );
  persistSession(res.user);
  return res;
}

export async function saveAddress(payload: {
  recipient_name: string;
  phone: string;
  line_1: string;
  line_2?: string;
  city: string;
  state: string;
  pincode: string;
  is_default?: boolean;
}): Promise<DashboardAddress> {
  const res = await apiFetch<{ success: boolean; address: DashboardAddress }>(
    "/api/account/addresses",
    {
      method: "POST",
      body: JSON.stringify(payload),
    }
  );
  return res.address;
}

function clearLocalSession(): void {
  if (typeof window !== "undefined") {
    localStorage.removeItem(AUTH_USER_KEY);
    setAuthToken(null);
    window.dispatchEvent(new CustomEvent("henley-auth-changed", { detail: null }));
  }
}

export async function logoutUser(): Promise<void> {
  try {
    if (getAuthToken()) {
      await apiFetch("/api/auth/logout", { method: "POST" });
    }
  } catch {
    // Proceed with local logout even if network call fails
  } finally {
    clearLocalSession();
  }
}

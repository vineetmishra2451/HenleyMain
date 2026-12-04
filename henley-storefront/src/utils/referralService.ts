/**
 * Henley Botanical Reserve — Customer Referral & Wallet Service
 *
 * Rules:
 * - Referee receives flat 10% off on their first order above ₹500.
 * - Referrer receives 20% of the cart value as store credit in their wallet.
 * All validation, balances, and transactions are backed by PostgreSQL via Laravel API.
 */

import { apiFetch } from "./apiClient";
import { getAuthenticatedUser } from "./authService";

export interface ReferralValidationResult {
  valid: boolean;
  code: string;
  discountPercent: number;
  discountAmount: number;
  referrerCreditPercent: number;
  referrerCreditAmount: number;
  referrerName: string | null;
  message: string;
}

export interface WalletTransaction {
  id: string;
  type: "credit" | "debit";
  amount: number;
  balanceAfter: number;
  description: string;
  date: string;
}

const REFERRAL_COOKIE_KEY = "henley_active_referral_code";

/**
 * Capture referral code from URL search param ?ref=...
 */
export function captureReferralCodeFromUrl(): string | null {
  if (typeof window === "undefined") return null;

  const urlParams = new URLSearchParams(window.location.search);
  const refCode = urlParams.get("ref");

  if (refCode) {
    const clean = refCode.trim().toUpperCase();
    localStorage.setItem(REFERRAL_COOKIE_KEY, clean);
    return clean;
  }

  return localStorage.getItem(REFERRAL_COOKIE_KEY);
}

export function getActiveReferralCode(): string | null {
  if (typeof window === "undefined") return null;
  return localStorage.getItem(REFERRAL_COOKIE_KEY);
}

export function clearActiveReferralCode(): void {
  if (typeof window === "undefined") return;
  localStorage.removeItem(REFERRAL_COOKIE_KEY);
}

/**
 * Get authenticated customer's real referral code (null when signed out).
 */
export function getUserReferralCode(): string | null {
  const user = getAuthenticatedUser();
  return user?.referralCode || null;
}

/**
 * Update authenticated customer's custom sharing code in PostgreSQL.
 */
export async function updateUserReferralCode(newCode: string): Promise<string> {
  const clean = newCode.trim().toUpperCase().replace(/[^A-Z0-9-]/g, "");
  const res = await apiFetch<{ success: boolean; referralCode: string }>(
    "/api/account/referral-code",
    {
      method: "POST",
      body: JSON.stringify({ code: clean }),
    }
  );
  return res.referralCode;
}

/**
 * Validate a referral code against backend database & current cart subtotal.
 */
export async function validateReferralCode(
  code: string,
  cartTotal: number
): Promise<ReferralValidationResult> {
  const cleanCode = code.trim().toUpperCase();

  if (!cleanCode) {
    return {
      valid: false,
      code: "",
      discountPercent: 0,
      discountAmount: 0,
      referrerCreditPercent: 0,
      referrerCreditAmount: 0,
      referrerName: null,
      message: "Please enter a referral code.",
    };
  }

  try {
    const data = await apiFetch<{
      valid: boolean;
      code: string;
      discount_percent: number;
      discount_amount: number;
      referrer_credit_percent: number;
      referrer_credit_amount: number;
      referrer_name: string | null;
      message: string;
    }>(
      `/api/referral/validate?code=${encodeURIComponent(cleanCode)}&amount=${encodeURIComponent(
        String(cartTotal)
      )}`
    );

    return {
      valid: data.valid,
      code: data.code,
      discountPercent: data.discount_percent,
      discountAmount: data.discount_amount,
      referrerCreditPercent: data.referrer_credit_percent,
      referrerCreditAmount: data.referrer_credit_amount,
      referrerName: data.referrer_name,
      message: data.message,
    };
  } catch (err) {
    const msg =
      err instanceof Error
        ? err.message
        : "Unable to verify referral code with server. Please try again.";
    return {
      valid: false,
      code: cleanCode,
      discountPercent: 0,
      discountAmount: 0,
      referrerCreditPercent: 0,
      referrerCreditAmount: 0,
      referrerName: null,
      message: msg,
    };
  }
}

/**
 * Retrieve authenticated customer's real wallet balance (0 when signed out).
 */
export function getWalletBalance(): number {
  const user = getAuthenticatedUser();
  return user?.walletBalance ?? 0;
}

/**
 * Henley Family Rewards — Storefront API Client
 */

import { apiFetch } from "./apiClient";

export interface RewardPackRuleItem {
  id?: number;
  packLabel: string;
  weightGrams: number;
  customerPoints: number;
  customerRupeeValue: number;
  distributorPurchasePoints?: number;
  distributorSalePoints?: number;
  distributorTotalPoints?: number;
}

export interface RewardGiftItem {
  id: number;
  audience?: string;
  title: string;
  subtitle: string | null;
  category: string | null;
  iconEmoji: string;
  imageUrl?: string | null;
  pointsRequired: number;
  estimatedValueInr: number;
  inStock: boolean;
  eligible?: boolean;
  progressPercent?: number;
}

export interface RewardRedemptionItem {
  id: number;
  redemptionNumber: string;
  giftTitle: string;
  pointsSpent: number;
  estimatedValueInr: number;
  status: string;
  statusLabel: string;
  courierName: string | null;
  trackingNumber: string | null;
  trackingUrl: string | null;
  createdAt: string;
  dispatchedAt: string | null;
  deliveredAt: string | null;
}

export interface RewardTransactionItem {
  id: string;
  type: "credit" | "debit";
  source: string;
  sourceLabel: string;
  points: number;
  balanceAfter: number;
  description: string;
  date: string;
}

export interface RewardsCatalogResponse {
  success: boolean;
  program: {
    name: string;
    customerPointsPerRupee: number;
    distributorRupeePerPoint: number;
  };
  packRules: RewardPackRuleItem[];
  customerGifts: RewardGiftItem[];
  distributorGifts: RewardGiftItem[];
}

export interface AccountRewardsResponse {
  success: boolean;
  wallet: {
    pointsBalance: number;
    rewardValueInr: number;
    pointsPerRupee: number;
  };
  packRules: RewardPackRuleItem[];
  gifts: RewardGiftItem[];
  redemptions: RewardRedemptionItem[];
  transactions: RewardTransactionItem[];
}

export async function fetchRewardsCatalog(): Promise<RewardsCatalogResponse> {
  return apiFetch<RewardsCatalogResponse>("/api/rewards/catalog");
}

export async function fetchAccountRewards(): Promise<AccountRewardsResponse> {
  return apiFetch<AccountRewardsResponse>("/api/account/rewards");
}

export async function claimPackQrCode(code: string): Promise<{
  success: boolean;
  message: string;
  claim: {
    points: number;
    balance: number;
    rupee_value: number;
    pack_label: string;
    product_name: string;
    unit_code: string;
  };
}> {
  return apiFetch("/api/account/rewards/claim-qr", {
    method: "POST",
    body: JSON.stringify({ code }),
  });
}

export async function redeemCustomerGift(payload: {
  gift_id: number;
  recipient_name: string;
  recipient_phone: string;
  line_1: string;
  city: string;
  state: string;
  pincode: string;
}): Promise<{
  success: boolean;
  message: string;
  newBalance: number;
}> {
  return apiFetch("/api/account/rewards/redeem", {
    method: "POST",
    body: JSON.stringify(payload),
  });
}

"use client";

import React, { useCallback, useEffect, useState } from "react";
import Button from "./Button";
import { AuthUser, DashboardAddress } from "@/utils/authService";
import {
  AccountRewardsResponse,
  claimPackQrCode,
  fetchAccountRewards,
  redeemCustomerGift,
  RewardGiftItem,
} from "@/utils/rewardService";

interface CustomerRewardsTabProps {
  user: AuthUser;
  defaultAddress?: DashboardAddress;
  initialClaimCode?: string;
}

export default function CustomerRewardsTab({
  user,
  defaultAddress,
  initialClaimCode,
}: CustomerRewardsTabProps) {
  const [data, setData] = useState<AccountRewardsResponse | null>(null);
  const [loading, setLoading] = useState(true);

  // QR Scan & Earn state
  const [qrCode, setQrCode] = useState(initialClaimCode || "");
  const [claiming, setClaiming] = useState(false);
  const [claimMessage, setClaimMessage] = useState<string | null>(null);
  const [claimError, setClaimError] = useState<string | null>(null);

  // Redeem Gift Modal state
  const [redeemingGift, setRedeemingGift] = useState<RewardGiftItem | null>(null);
  const [recipientName, setRecipientName] = useState(defaultAddress?.recipientName || user.name || "");
  const [recipientPhone, setRecipientPhone] = useState(defaultAddress?.phone || user.phone || "");
  const [addrLine1, setAddrLine1] = useState(defaultAddress?.line1 || "");
  const [addrCity, setAddrCity] = useState(defaultAddress?.city || "");
  const [addrState, setAddrState] = useState(defaultAddress?.state || "");
  const [addrPin, setAddrPin] = useState(defaultAddress?.pincode || "");
  const [redeemSaving, setRedeemSaving] = useState(false);
  const [redeemFeedback, setRedeemFeedback] = useState<string | null>(null);
  const [redeemError, setRedeemError] = useState<string | null>(null);

  const loadRewards = useCallback(async () => {
    try {
      const res = await fetchAccountRewards();
      setData(res);
    } catch {
      // ignore transient error
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    loadRewards();
  }, [loadRewards]);

  useEffect(() => {
    if (defaultAddress) {
      setRecipientName((prev) => prev || defaultAddress.recipientName);
      setRecipientPhone((prev) => prev || defaultAddress.phone);
      setAddrLine1((prev) => prev || defaultAddress.line1);
      setAddrCity((prev) => prev || defaultAddress.city);
      setAddrState((prev) => prev || defaultAddress.state);
      setAddrPin((prev) => prev || defaultAddress.pincode);
    }
  }, [defaultAddress]);

  const handleClaimQr = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!qrCode.trim()) return;
    setClaimError(null);
    setClaimMessage(null);
    setClaiming(true);
    try {
      const res = await claimPackQrCode(qrCode.trim());
      setClaimMessage(res.message);
      setQrCode("");
      await loadRewards();
    } catch (err) {
      setClaimError(err instanceof Error ? err.message : "Could not claim this QR code.");
    } finally {
      setClaiming(false);
    }
  };

  const handleConfirmRedeem = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!redeemingGift) return;
    setRedeemError(null);
    setRedeemFeedback(null);
    setRedeemSaving(true);
    try {
      const res = await redeemCustomerGift({
        gift_id: redeemingGift.id,
        recipient_name: recipientName.trim(),
        recipient_phone: recipientPhone.trim(),
        line_1: addrLine1.trim(),
        city: addrCity.trim(),
        state: addrState.trim() || "India",
        pincode: addrPin.trim(),
      });
      setRedeemFeedback(res.message);
      setRedeemingGift(null);
      await loadRewards();
    } catch (err) {
      setRedeemError(err instanceof Error ? err.message : "Could not redeem gift.");
    } finally {
      setRedeemSaving(false);
    }
  };

  if (loading) {
    return (
      <div className="p-10 text-center text-xs font-sans text-charcoal/55 bg-sand/20 border border-border rounded-xl">
        Loading your Henley Family Rewards wallet...
      </div>
    );
  }

  const pointsBalance = data?.wallet.pointsBalance ?? 0;
  const rewardValueInr = data?.wallet.rewardValueInr ?? 0;
  const packRules = data?.packRules ?? [];
  const gifts = data?.gifts ?? [];
  const redemptions = data?.redemptions ?? [];
  const transactions = data?.transactions ?? [];

  return (
    <div className="space-y-6">
      {/* Wallet Banner + QR Scan & Earn */}
      <div className="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <div className="lg:col-span-6 rounded-2xl bg-gradient-to-br from-maroon via-[#5a1728] to-[#390c17] text-ivory p-6 flex flex-col justify-between gap-4 border border-gold/30">
          <div className="space-y-1">
            <span className="text-[10px] font-sans uppercase tracking-[0.22em] text-gold font-semibold">
              ✦ Henley Family Rewards · Retail Customer
            </span>
            <h3 className="font-serif text-2xl sm:text-3xl font-normal">
              {pointsBalance.toLocaleString("en-IN")} Points
            </h3>
            <p className="text-xs text-ivory/80">
              Reward Value: <strong className="text-gold">₹{rewardValueInr.toLocaleString("en-IN")}</strong> (3 Points = ₹1 Reward Value)
            </p>
          </div>

          <div className="grid grid-cols-3 sm:grid-cols-6 gap-1.5 pt-2">
            {packRules.map((rule) => (
              <div key={rule.packLabel} className="rounded-lg bg-white/10 px-2 py-1.5 text-center">
                <div className="text-[10px] text-ivory/75">{rule.packLabel}</div>
                <div className="text-xs font-mono font-bold text-gold">{rule.customerPoints}pt</div>
              </div>
            ))}
          </div>
        </div>

        <div className="lg:col-span-6 rounded-2xl bg-sand/35 border border-border p-6 space-y-3">
          <div>
            <h3 className="font-serif text-lg text-charcoal">QR Code Scan &amp; Earn</h3>
            <p className="text-xs text-charcoal/65">
              Bought a Henley tea pack from a retail store? Enter the unique code printed under the QR sticker (e.g.{" "}
              <span className="font-mono font-semibold text-maroon">HNL-A7K9-M2P4</span>) to claim your points instantly.
            </p>
          </div>

          <form onSubmit={handleClaimQr} className="flex flex-col sm:flex-row gap-2">
            <input
              type="text"
              value={qrCode}
              onChange={(e) => setQrCode(e.target.value.toUpperCase())}
              placeholder="Enter pack code e.g. HNL-XXXX-YYYY"
              className="flex-1 h-10 px-3.5 bg-white border border-border rounded-lg font-mono text-xs uppercase text-charcoal placeholder:text-charcoal/35 focus:outline-none focus:border-maroon"
            />
            <Button type="submit" variant="primary" className="!h-10 !text-xs shrink-0" disabled={claiming}>
              {claiming ? "Claiming..." : "Claim Points →"}
            </Button>
          </form>

          {claimMessage && (
            <div className="p-2.5 rounded-lg bg-success/10 border border-success/30 text-xs text-success font-medium">
              ✓ {claimMessage}
            </div>
          )}
          {claimError && (
            <div className="p-2.5 rounded-lg bg-danger/10 border border-danger/30 text-xs text-danger">
              {claimError}
            </div>
          )}
        </div>
      </div>

      {redeemFeedback && (
        <div className="p-3.5 rounded-xl bg-success/10 border border-success/30 text-xs font-sans text-success font-medium">
          🎁 {redeemFeedback}
        </div>
      )}

      {/* Redeem Modal Form */}
      {redeemingGift && (
        <form
          onSubmit={handleConfirmRedeem}
          className="rounded-2xl bg-white border-2 border-maroon/40 p-6 space-y-4 shadow-sm"
        >
          <div className="flex items-start justify-between gap-2">
            <div>
              <p className="text-[11px] uppercase tracking-wider text-gold font-semibold">
                Confirm Gift Delivery
              </p>
              <h4 className="font-serif text-xl text-charcoal">
                {redeemingGift.iconEmoji} {redeemingGift.title} —{" "}
                <span className="text-maroon">{redeemingGift.pointsRequired.toLocaleString("en-IN")} Points</span>
              </h4>
            </div>
            <button
              type="button"
              onClick={() => setRedeemingGift(null)}
              className="text-xs text-charcoal/50 hover:text-charcoal cursor-pointer"
            >
              ✕ Close
            </button>
          </div>

          {redeemError && (
            <div className="p-2.5 rounded-lg bg-danger/10 border border-danger/30 text-xs text-danger">
              {redeemError}
            </div>
          )}

          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs font-sans">
            <input
              type="text"
              required
              value={recipientName}
              onChange={(e) => setRecipientName(e.target.value)}
              placeholder="Recipient Full Name *"
              className="h-10 px-3 bg-ivory/40 border border-border rounded-lg"
            />
            <input
              type="tel"
              required
              value={recipientPhone}
              onChange={(e) => setRecipientPhone(e.target.value)}
              placeholder="Mobile Number *"
              className="h-10 px-3 bg-ivory/40 border border-border rounded-lg"
            />
            <input
              type="text"
              required
              value={addrLine1}
              onChange={(e) => setAddrLine1(e.target.value)}
              placeholder="Full Street Address *"
              className="sm:col-span-2 h-10 px-3 bg-ivory/40 border border-border rounded-lg"
            />
            <input
              type="text"
              required
              value={addrCity}
              onChange={(e) => setAddrCity(e.target.value)}
              placeholder="City *"
              className="h-10 px-3 bg-ivory/40 border border-border rounded-lg"
            />
            <div className="grid grid-cols-2 gap-2">
              <input
                type="text"
                value={addrState}
                onChange={(e) => setAddrState(e.target.value)}
                placeholder="State"
                className="h-10 px-3 bg-ivory/40 border border-border rounded-lg"
              />
              <input
                type="text"
                required
                maxLength={6}
                value={addrPin}
                onChange={(e) => setAddrPin(e.target.value.replace(/\D/g, ""))}
                placeholder="6-digit PIN *"
                className="h-10 px-3 bg-ivory/40 border border-border rounded-lg font-mono"
              />
            </div>
          </div>

          <div className="flex items-center gap-3">
            <Button type="submit" variant="primary" className="!h-10 !text-xs" disabled={redeemSaving}>
              {redeemSaving ? "Submitting..." : `Confirm & Redeem (${redeemingGift.pointsRequired.toLocaleString("en-IN")} Pts)`}
            </Button>
            <button
              type="button"
              onClick={() => setRedeemingGift(null)}
              className="text-xs text-charcoal/60 hover:text-charcoal cursor-pointer"
            >
              Cancel
            </button>
          </div>
        </form>
      )}

      {/* Premium Gifts Grid */}
      <div className="space-y-3">
        <div className="flex items-center justify-between">
          <h3 className="font-serif text-xl text-charcoal">Redeem Premium Gifts</h3>
          <a href="/rewards" className="text-xs text-maroon hover:underline font-medium">
            View Full Program Chart →
          </a>
        </div>

        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
          {gifts.map((gift) => {
            const pct = gift.progressPercent ?? 0;
            const eligible = Boolean(gift.eligible);
            return (
              <div
                key={gift.id}
                className={`rounded-xl border p-4 flex flex-col justify-between gap-3 ${
                  eligible ? "bg-white border-maroon/40 shadow-xs" : "bg-sand/20 border-border"
                }`}
              >
                <div className="flex items-start justify-between gap-2">
                  <div className="flex items-center gap-3">
                    <span className="w-11 h-11 rounded-xl bg-sand/70 flex items-center justify-center text-2xl">
                      {gift.iconEmoji || "🎁"}
                    </span>
                    <div>
                      <p className="text-sm font-semibold text-charcoal">{gift.title}</p>
                      <p className="text-xs font-mono font-bold text-maroon">
                        {gift.pointsRequired.toLocaleString("en-IN")} Pts · ₹{gift.estimatedValueInr.toLocaleString("en-IN")}
                      </p>
                    </div>
                  </div>
                  {eligible && (
                    <span className="px-2 py-0.5 rounded-full bg-success/15 text-success text-[10px] font-semibold">
                      Ready
                    </span>
                  )}
                </div>

                <div className="space-y-1">
                  <div className="flex justify-between text-[11px] text-charcoal/60">
                    <span>{pct}% reached</span>
                    {!eligible && (
                      <span>
                        {Math.max(0, gift.pointsRequired - pointsBalance).toLocaleString("en-IN")} pts to go
                      </span>
                    )}
                  </div>
                  <div className="h-1.5 w-full rounded-full bg-border overflow-hidden">
                    <div
                      className={`h-full rounded-full ${eligible ? "bg-success" : "bg-maroon"}`}
                      style={{ width: `${pct}%` }}
                    />
                  </div>
                </div>

                <button
                  type="button"
                  disabled={!eligible}
                  onClick={() => {
                    setRedeemError(null);
                    setRedeemingGift(gift);
                  }}
                  className={`w-full py-2 px-3 rounded-lg text-xs font-sans font-semibold transition ${
                    eligible
                      ? "bg-maroon text-ivory hover:bg-maroon/90 cursor-pointer"
                      : "bg-sand text-charcoal/45 cursor-not-allowed"
                  }`}
                >
                  {eligible ? `Redeem ${gift.title} →` : `Earn More Points (${pct}%)`}
                </button>
              </div>
            );
          })}
        </div>
      </div>

      {/* Redemptions Tracking & Points Ledger */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-5">
        <div className="rounded-xl bg-sand/20 border border-border p-5 space-y-3">
          <h4 className="font-serif text-lg text-charcoal">Gift Delivery &amp; Redemptions</h4>
          {redemptions.length === 0 ? (
            <p className="text-xs text-charcoal/55 py-4 text-center">
              No gift redemptions yet. Collect 900 points to claim your Premium Tea Cup Set!
            </p>
          ) : (
            <div className="divide-y divide-border/60 text-xs font-sans">
              {redemptions.map((r) => (
                <div key={r.id} className="py-2.5 flex items-center justify-between gap-2">
                  <div>
                    <p className="font-semibold text-charcoal">{r.giftTitle}</p>
                    <p className="text-[11px] text-charcoal/55">
                      {r.redemptionNumber} · {r.pointsSpent.toLocaleString("en-IN")} pts · {r.createdAt}
                    </p>
                    {r.trackingNumber && (
                      <p className="text-[11px] text-maroon font-medium mt-0.5">
                        {r.courierName} · AWB: {r.trackingNumber}
                      </p>
                    )}
                  </div>
                  <span className="px-2.5 py-0.5 rounded-full bg-white border border-border text-[10px] font-semibold text-charcoal shrink-0">
                    {r.statusLabel}
                  </span>
                </div>
              ))}
            </div>
          )}
        </div>

        <div className="rounded-xl bg-sand/20 border border-border p-5 space-y-3">
          <h4 className="font-serif text-lg text-charcoal">Points History</h4>
          {transactions.length === 0 ? (
            <p className="text-xs text-charcoal/55 py-4 text-center">
              Points are earned automatically on online purchases and pack QR scans.
            </p>
          ) : (
            <div className="divide-y divide-border/60 text-xs font-sans">
              {transactions.map((tx) => (
                <div key={tx.id} className="py-2.5 flex items-center justify-between gap-2">
                  <div>
                    <p className="font-medium text-charcoal">{tx.description}</p>
                    <p className="text-[11px] text-charcoal/50">
                      {tx.date} · Bal: {tx.balanceAfter.toLocaleString("en-IN")} pts
                    </p>
                  </div>
                  <span
                    className={`font-mono font-bold shrink-0 ${
                      tx.type === "credit" ? "text-success" : "text-danger"
                    }`}
                  >
                    {tx.type === "credit" ? "+" : "-"}
                    {tx.points.toLocaleString("en-IN")}
                  </span>
                </div>
              ))}
            </div>
          )}
        </div>
      </div>
    </div>
  );
}

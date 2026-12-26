"use client";

import React, { useState, useEffect, useCallback } from "react";
import Button from "./Button";
import LocationPromptModal from "./LocationPromptModal";
import CustomerRewardsTab from "./CustomerRewardsTab";
import {
  AuthUser,
  AccountDashboardData,
  fetchAccountDashboard,
  updateUserProfile,
  saveAddress,
  logoutUser,
  buildAuthenticatedBillingUrl,
} from "@/utils/authService";
import { getSavedLocation, LocationServiceResult } from "@/utils/locationService";

interface AccountDashboardProps {
  user: AuthUser;
  onLogout?: () => void;
}

export default function AccountDashboard({ user, onLogout }: AccountDashboardProps) {
  const [activeTab, setActiveTab] = useState<"orders" | "rewards" | "addresses" | "referrals" | "profile">("orders");
  const [initialClaimCode, setInitialClaimCode] = useState<string>("");
  const [savedLocation, setSavedLocation] = useState<LocationServiceResult | null>(null);
  const [locationModalOpen, setLocationModalOpen] = useState(false);
  const [copiedCode, setCopiedCode] = useState(false);

  const [dashboard, setDashboard] = useState<AccountDashboardData | null>(null);
  const [loading, setLoading] = useState(true);

  // Profile Form State
  const [fullName, setFullName] = useState(user.name);
  const [phone, setPhone] = useState(user.phone || "");
  const [profileSaving, setProfileSaving] = useState(false);
  const [profileMessage, setProfileMessage] = useState<string | null>(null);

  // New Address Form State
  const [showAddressForm, setShowAddressForm] = useState(false);
  const [addrLine1, setAddrLine1] = useState("");
  const [addrCity, setAddrCity] = useState("");
  const [addrState, setAddrState] = useState("");
  const [addrPin, setAddrPin] = useState("");
  const [addrSaving, setAddrSaving] = useState(false);
  const [addrError, setAddrError] = useState<string | null>(null);

  const loadDashboard = useCallback(async () => {
    setLoading(true);
    try {
      const data = await fetchAccountDashboard();
      setDashboard(data);
      setFullName(data.user.name);
      setPhone(data.user.phone || "");
    } catch {
      // Keep current session state on transient error
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    setSavedLocation(getSavedLocation());
    if (typeof window !== "undefined") {
      const params = new URLSearchParams(window.location.search);
      const tabParam = params.get("tab");
      const claimParam = params.get("claim_code");
      if (claimParam) {
        setInitialClaimCode(claimParam.toUpperCase());
        setActiveTab("rewards");
      } else if (tabParam === "rewards") {
        setActiveTab("rewards");
      }
    }
    loadDashboard();
  }, [loadDashboard]);

  const activeUser = dashboard?.user ?? user;
  const walletBalance = dashboard?.metrics.walletBalance ?? activeUser.walletBalance ?? 0;
  const rewardPointsBalance = dashboard?.metrics.rewardPointsBalance ?? activeUser.rewardPointsBalance ?? 0;
  const orders = dashboard?.orders ?? [];
  const addresses = dashboard?.addresses ?? [];
  const transactions = dashboard?.walletTransactions ?? [];
  const referralCode = activeUser.referralCode;
  const referralEarnings = dashboard?.metrics.referralEarnings ?? 0;
  const activeOrdersCount = dashboard?.metrics.activeOrdersCount ?? 0;

  const shareUrl =
    typeof window !== "undefined"
      ? `${window.location.origin}/?ref=${referralCode}`
      : `https://henleytea.com/?ref=${referralCode}`;

  const handleCopy = () => {
    if (typeof navigator !== "undefined" && navigator.clipboard) {
      navigator.clipboard.writeText(shareUrl);
      setCopiedCode(true);
      setTimeout(() => setCopiedCode(false), 2000);
    }
  };

  const handleSignOut = async () => {
    await logoutUser();
    if (onLogout) {
      onLogout();
    } else {
      window.location.reload();
    }
  };

  const handleSaveProfile = async (e: React.FormEvent) => {
    e.preventDefault();
    setProfileSaving(true);
    setProfileMessage(null);
    try {
      const updated = await updateUserProfile({ name: fullName.trim(), phone: phone.trim() });
      setDashboard((prev) => (prev ? { ...prev, user: updated } : prev));
      setProfileMessage("Your profile details have been updated.");
    } catch (err) {
      setProfileMessage(err instanceof Error ? err.message : "Unable to save profile.");
    } finally {
      setProfileSaving(false);
    }
  };

  const handleAddAddress = async (e: React.FormEvent) => {
    e.preventDefault();
    setAddrError(null);
    setAddrSaving(true);
    try {
      await saveAddress({
        recipient_name: fullName.trim() || activeUser.name,
        phone: phone.trim() || activeUser.phone || "0000000000",
        line_1: addrLine1.trim(),
        city: addrCity.trim(),
        state: addrState.trim() || "India",
        pincode: addrPin.trim(),
        is_default: true,
      });
      setAddrLine1("");
      setAddrCity("");
      setAddrState("");
      setAddrPin("");
      setShowAddressForm(false);
      await loadDashboard();
    } catch (err) {
      setAddrError(err instanceof Error ? err.message : "Unable to save address.");
    } finally {
      setAddrSaving(false);
    }
  };

  return (
    <div className="w-full bg-ivory text-charcoal py-8 lg:py-14">
      <div className="henley-container space-y-10">
        {/* ── 1. PATRON HEADER ───────────────────────────────── */}
        <div className="bg-sand/50 border border-border rounded-2xl p-6 sm:p-8 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-6 shadow-2xs">
          <div className="flex items-center gap-4 sm:gap-5">
            <div className="w-16 h-16 sm:w-20 sm:h-20 rounded-full bg-maroon text-gold font-serif text-2xl sm:text-3xl flex items-center justify-center border-2 border-gold/40 shadow-xs flex-shrink-0">
              {(activeUser.name || "H")
                .split(" ")
                .map((n) => n[0])
                .join("")
                .slice(0, 2)
                .toUpperCase()}
            </div>
            <div className="space-y-1">
              <div className="flex flex-wrap items-center gap-2">
                <h1 className="font-serif text-2xl sm:text-3xl text-charcoal font-normal">
                  {activeUser.name}
                </h1>
                <span className="px-2.5 py-0.5 rounded-full bg-maroon text-gold font-sans text-[10px] uppercase font-semibold tracking-wider">
                  ✦ {activeUser.tier || "Henley Member"}
                </span>
              </div>
              <p className="text-xs font-sans text-charcoal/65">
                {activeUser.email}
                {activeUser.phone ? ` · ${activeUser.phone}` : ""}
              </p>
              <p className="text-[11px] font-sans text-charcoal/50">
                Member since {activeUser.memberSince || new Date().getFullYear()}
              </p>
            </div>
          </div>

          <div className="flex items-center gap-3 self-stretch sm:self-auto">
            <a href="/shop" className="flex-1 sm:flex-initial">
              <Button variant="secondary" className="w-full !h-10 !text-xs">
                Explore Reserves →
              </Button>
            </a>
            <button
              onClick={handleSignOut}
              className="px-4 h-10 rounded-xl border border-border bg-white text-xs font-sans text-charcoal/70 hover:text-danger hover:border-danger/40 transition cursor-pointer flex-shrink-0"
              aria-label="Sign out of account"
            >
              Sign Out
            </button>
          </div>
        </div>

        {/* ── 2. QUICK METRICS OVERVIEW ───────────────────────── */}
        <div className="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
          <div className="p-4 sm:p-5 rounded-xl bg-sand/30 border border-border/80 space-y-1">
            <span className="text-[10px] sm:text-xs font-sans text-charcoal/60 uppercase tracking-wider">
              Store Credit Wallet
            </span>
            <p className="font-serif text-2xl sm:text-3xl text-maroon font-normal">
              ₹{walletBalance.toLocaleString("en-IN")}
            </p>
            <p className="text-[11px] text-charcoal/50">Redeemable at checkout</p>
          </div>

          <div className="p-4 sm:p-5 rounded-xl bg-sand/30 border border-border/80 space-y-1">
            <span className="text-[10px] sm:text-xs font-sans text-charcoal/60 uppercase tracking-wider">
              Active Consignments
            </span>
            <p className="font-serif text-2xl sm:text-3xl text-charcoal font-normal">
              {activeOrdersCount}
            </p>
            <p className="text-[11px] text-charcoal/50">
              {orders.length} total order{orders.length === 1 ? "" : "s"}
            </p>
          </div>

          <div className="p-4 sm:p-5 rounded-xl bg-sand/30 border border-border/80 space-y-1">
            <span className="text-[10px] sm:text-xs font-sans text-charcoal/60 uppercase tracking-wider">
              Referral Earnings
            </span>
            <p className="font-serif text-2xl sm:text-3xl text-charcoal font-normal">
              ₹{referralEarnings.toLocaleString("en-IN")}
            </p>
            <p className="text-[11px] text-charcoal/50">20% earned on friend orders</p>
          </div>

          <div className="p-4 sm:p-5 rounded-xl bg-sand/30 border border-border/80 space-y-1">
            <span className="text-[10px] sm:text-xs font-sans text-charcoal/60 uppercase tracking-wider">
              Delivery Destination
            </span>
            <p className="font-serif text-xl sm:text-2xl text-charcoal font-normal truncate">
              {savedLocation?.city || addresses[0]?.city || "Not Set"}
            </p>
            <p className="text-[11px] text-charcoal/50">
              {savedLocation?.pincode
                ? `PIN ${savedLocation.pincode}`
                : addresses[0]?.pincode
                ? `PIN ${addresses[0].pincode}`
                : "Select PIN in header"}
            </p>
          </div>
        </div>

        {/* ── 3. TABS NAVIGATION ─────────────────────────────── */}
        <div className="space-y-6">
          <div className="flex border-b border-border/80 gap-6 sm:gap-8 overflow-x-auto text-xs sm:text-sm font-sans">
            {[
              { id: "orders", label: `Consignments & Orders (${orders.length})`, icon: "📦" },
              { id: "rewards", label: `Family Rewards (${rewardPointsBalance.toLocaleString("en-IN")} pts)`, icon: "🏆" },
              { id: "addresses", label: `Saved Addresses (${addresses.length})`, icon: "📍" },
              { id: "referrals", label: "Connoisseur Circle & Wallet", icon: "🎁" },
              { id: "profile", label: "Personal Details", icon: "⚙️" },
            ].map((tab) => (
              <button
                key={tab.id}
                type="button"
                onClick={() => setActiveTab(tab.id as "orders" | "rewards" | "addresses" | "referrals" | "profile")}
                className={`
                  pb-3.5 flex items-center gap-2 border-b-2 font-medium transition-all whitespace-nowrap cursor-pointer
                  ${
                    activeTab === tab.id
                      ? "border-maroon text-maroon font-semibold"
                      : "border-transparent text-charcoal/60 hover:text-charcoal"
                  }
                `}
              >
                <span>{tab.icon}</span>
                <span>{tab.label}</span>
              </button>
            ))}
          </div>

          {/* ── TAB 1: ORDERS ─────────────────────────────────── */}
          {activeTab === "orders" && (
            <div className="space-y-4">
              {loading ? (
                <div className="p-10 text-center text-xs font-sans text-charcoal/55 bg-sand/20 border border-border rounded-xl">
                  Loading your consignment history...
                </div>
              ) : orders.length === 0 ? (
                <div className="p-10 text-center bg-sand/20 border border-border rounded-xl space-y-4">
                  <p className="font-serif text-xl text-charcoal">No orders placed yet</p>
                  <p className="text-xs font-sans text-charcoal/60 max-w-md mx-auto">
                    Your confirmed botanical allocations and live shipment tracking details will appear here once you place your first order.
                  </p>
                  <a href="/shop" className="inline-block">
                    <Button variant="primary" className="!text-xs">
                      Browse Botanical Collection →
                    </Button>
                  </a>
                </div>
              ) : (
                orders.map((order) => (
                  <div
                    key={order.id}
                    className="bg-sand/20 border border-border rounded-xl p-5 sm:p-6 space-y-4 shadow-2xs"
                  >
                    <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-3 border-b border-border/70">
                      <div>
                        <div className="flex flex-wrap items-center gap-2">
                          <span className="font-mono text-xs font-bold text-maroon">
                            Consignment #{order.orderNumber}
                          </span>
                          {order.isB2b && order.buyerGstin && (
                            <span className="px-2 py-0.5 rounded-full bg-maroon/10 text-maroon font-mono text-[10px] font-semibold">
                              B2B · GSTIN {order.buyerGstin}
                            </span>
                          )}
                        </div>
                        <p className="text-[11px] text-charcoal/50 mt-0.5">
                          Placed on {order.placedAt} · Payment: {order.paymentStatusLabel}
                          {order.buyerBusinessName ? ` · ${order.buyerBusinessName}` : ""}
                        </p>
                      </div>
                      <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-sand text-charcoal text-xs font-sans font-medium self-start sm:self-auto">
                        <span>{order.statusLabel}</span>
                      </span>
                    </div>

                    <div className="divide-y divide-border/50 text-xs font-sans">
                      {order.items.map((item, idx) => (
                        <div key={idx} className="py-2 flex items-center justify-between">
                          <div>
                            <p className="font-medium text-charcoal">{item.name}</p>
                            <p className="text-[11px] text-charcoal/55">
                              {item.variant} × {item.quantity}
                            </p>
                          </div>
                          <span className="font-mono font-semibold text-charcoal">
                            ₹{item.lineTotal.toLocaleString("en-IN")}
                          </span>
                        </div>
                      ))}
                    </div>

                    {/* GST Tax Invoices & Credit Notes */}
                    {((order.invoices && order.invoices.length > 0) ||
                      (order.creditNotes && order.creditNotes.length > 0)) && (
                      <div className="pt-3 border-t border-border/60 space-y-2.5">
                        {order.invoices && order.invoices.length > 0 && (
                          <div className="space-y-2">
                            {order.invoices.map((inv) => (
                              <div
                                key={inv.id}
                                className="flex flex-wrap items-center justify-between gap-2 px-3.5 py-2.5 rounded-lg bg-white border border-border/75 text-xs font-sans"
                              >
                                <div className="flex flex-wrap items-center gap-2">
                                  <span className="px-2 py-0.5 rounded bg-sand text-charcoal font-mono text-[10px] font-semibold uppercase">
                                    {inv.invoiceType} Tax Invoice
                                  </span>
                                  <span className="font-mono font-semibold text-charcoal">
                                    {inv.invoiceNumber}
                                  </span>
                                  <span className="text-[11px] text-charcoal/55">
                                    {inv.issuedAt} · GST ₹{inv.taxAmount.toLocaleString("en-IN")}
                                  </span>
                                </div>
                                <div className="flex items-center gap-2">
                                  <a
                                    href={buildAuthenticatedBillingUrl(inv.printPath)}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="px-2.5 py-1 rounded-md border border-border bg-ivory/60 text-charcoal hover:border-maroon hover:text-maroon text-[11px] font-medium transition"
                                  >
                                    View Invoice
                                  </a>
                                  <a
                                    href={buildAuthenticatedBillingUrl(inv.pdfPath)}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="px-2.5 py-1 rounded-md bg-maroon text-ivory hover:bg-maroon/90 text-[11px] font-medium transition"
                                  >
                                    Download PDF
                                  </a>
                                </div>
                              </div>
                            ))}
                          </div>
                        )}

                        {order.creditNotes && order.creditNotes.length > 0 && (
                          <div className="space-y-2">
                            {order.creditNotes.map((cn) => (
                              <div
                                key={cn.id}
                                className="flex flex-wrap items-center justify-between gap-2 px-3.5 py-2.5 rounded-lg bg-warning/10 border border-warning/30 text-xs font-sans"
                              >
                                <div className="flex flex-wrap items-center gap-2">
                                  <span className="px-2 py-0.5 rounded bg-warning/20 text-charcoal font-mono text-[10px] font-semibold uppercase">
                                    Credit Note
                                  </span>
                                  <span className="font-mono font-semibold text-charcoal">
                                    {cn.creditNoteNumber}
                                  </span>
                                  <span className="text-[11px] text-charcoal/70">
                                    {cn.reasonLabel} · ₹{cn.totalAmount.toLocaleString("en-IN")} ({cn.issuedAt})
                                  </span>
                                </div>
                                <div className="flex items-center gap-2">
                                  <a
                                    href={buildAuthenticatedBillingUrl(cn.printPath)}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="px-2.5 py-1 rounded-md border border-border bg-white text-charcoal hover:border-maroon hover:text-maroon text-[11px] font-medium transition"
                                  >
                                    View
                                  </a>
                                  <a
                                    href={buildAuthenticatedBillingUrl(cn.pdfPath)}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="px-2.5 py-1 rounded-md bg-charcoal text-ivory hover:bg-charcoal/90 text-[11px] font-medium transition"
                                  >
                                    Download Credit Note PDF
                                  </a>
                                </div>
                              </div>
                            ))}
                          </div>
                        )}
                      </div>
                    )}

                    <div className="pt-3 border-t border-border/60 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                      <p className="text-xs font-sans text-charcoal/70">
                        Total:{" "}
                        <span className="font-serif text-base font-semibold text-maroon">
                          ₹{order.grandTotal.toLocaleString("en-IN")}
                        </span>
                      </p>
                      <a href={`/track-order?order=${encodeURIComponent(order.orderNumber)}`}>
                        <Button variant="secondary" className="!h-9 !text-xs">
                          Track Consignment →
                        </Button>
                      </a>
                    </div>
                  </div>
                ))
              )}
            </div>
          )}

          {/* ── TAB 1B: FAMILY REWARDS ────────────────────────── */}
          {activeTab === "rewards" && (
            <CustomerRewardsTab
              user={activeUser}
              defaultAddress={addresses[0]}
              initialClaimCode={initialClaimCode}
            />
          )}

          {/* ── TAB 2: ADDRESSES ─────────────────────────────── */}
          {activeTab === "addresses" && (
            <div className="space-y-4">
              <div className="flex flex-wrap items-center justify-between gap-3">
                <p className="text-xs font-sans text-charcoal/65">
                  Manage your saved delivery addresses and check local PIN serviceability.
                </p>
                <div className="flex items-center gap-2">
                  <button
                    type="button"
                    onClick={() => setLocationModalOpen(true)}
                    className="px-3.5 py-2 rounded-lg border border-border bg-white text-xs font-sans text-charcoal hover:border-maroon hover:text-maroon transition cursor-pointer"
                  >
                    Check Delivery PIN
                  </button>
                  <button
                    type="button"
                    onClick={() => setShowAddressForm((prev) => !prev)}
                    className="px-3.5 py-2 rounded-lg bg-maroon text-ivory text-xs font-sans font-medium hover:bg-maroon/90 transition cursor-pointer"
                  >
                    {showAddressForm ? "Cancel" : "+ Add Address"}
                  </button>
                </div>
              </div>

              {showAddressForm && (
                <form
                  onSubmit={handleAddAddress}
                  className="bg-white border border-border rounded-xl p-5 grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs font-sans"
                >
                  {addrError && (
                    <p className="sm:col-span-2 text-danger bg-danger/10 px-3 py-2 rounded-lg">
                      {addrError}
                    </p>
                  )}
                  <div className="sm:col-span-2">
                    <label className="block text-charcoal/70 mb-1 font-medium">Street Address</label>
                    <input
                      type="text"
                      required
                      value={addrLine1}
                      onChange={(e) => setAddrLine1(e.target.value)}
                      placeholder="House / Flat, Street, Locality"
                      className="w-full h-10 px-3 bg-ivory/40 border border-border rounded-lg text-charcoal focus:outline-none focus:border-maroon"
                    />
                  </div>
                  <div>
                    <label className="block text-charcoal/70 mb-1 font-medium">City</label>
                    <input
                      type="text"
                      required
                      value={addrCity}
                      onChange={(e) => setAddrCity(e.target.value)}
                      placeholder="City"
                      className="w-full h-10 px-3 bg-ivory/40 border border-border rounded-lg text-charcoal focus:outline-none focus:border-maroon"
                    />
                  </div>
                  <div>
                    <label className="block text-charcoal/70 mb-1 font-medium">State</label>
                    <input
                      type="text"
                      required
                      value={addrState}
                      onChange={(e) => setAddrState(e.target.value)}
                      placeholder="State"
                      className="w-full h-10 px-3 bg-ivory/40 border border-border rounded-lg text-charcoal focus:outline-none focus:border-maroon"
                    />
                  </div>
                  <div>
                    <label className="block text-charcoal/70 mb-1 font-medium">6-Digit PIN Code</label>
                    <input
                      type="text"
                      required
                      maxLength={6}
                      value={addrPin}
                      onChange={(e) => setAddrPin(e.target.value.replace(/\D/g, ""))}
                      placeholder="400050"
                      className="w-full h-10 px-3 bg-ivory/40 border border-border rounded-lg font-mono text-charcoal focus:outline-none focus:border-maroon"
                    />
                  </div>
                  <div className="flex items-end">
                    <Button type="submit" variant="primary" className="w-full !h-10 !text-xs" disabled={addrSaving}>
                      {addrSaving ? "Saving..." : "Save Delivery Address"}
                    </Button>
                  </div>
                </form>
              )}

              {addresses.length === 0 ? (
                <div className="p-8 text-center bg-sand/20 border border-border rounded-xl text-xs font-sans text-charcoal/60">
                  No saved addresses yet. Add a delivery address above or complete an order at checkout.
                </div>
              ) : (
                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                  {addresses.map((addr) => (
                    <div
                      key={addr.id}
                      className="bg-white border border-border rounded-xl p-5 space-y-2 text-xs font-sans"
                    >
                      <div className="flex items-center justify-between">
                        <span className="font-semibold text-charcoal">{addr.recipientName}</span>
                        {addr.isDefault && (
                          <span className="px-2 py-0.5 rounded-full bg-sand text-gold text-[10px] uppercase font-semibold">
                            Default
                          </span>
                        )}
                      </div>
                      <p className="text-charcoal/70">
                        {addr.line1}
                        {addr.line2 ? `, ${addr.line2}` : ""}
                      </p>
                      <p className="text-charcoal/70">
                        {addr.city}, {addr.state} — <span className="font-mono font-semibold">{addr.pincode}</span>
                      </p>
                      <p className="text-charcoal/55">{addr.phone}</p>
                    </div>
                  ))}
                </div>
              )}
            </div>
          )}

          {/* ── TAB 3: REFERRALS & WALLET ─────────────────────── */}
          {activeTab === "referrals" && (
            <div className="space-y-6">
              <div className="bg-sand/30 border border-border rounded-xl p-6 flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div className="space-y-1">
                  <p className="text-[11px] uppercase tracking-wider text-gold font-semibold">
                    Your Personal Referral Code
                  </p>
                  <p className="font-mono text-2xl font-bold text-maroon">{referralCode}</p>
                  <p className="text-xs text-charcoal/65">
                    Friends receive 10% off orders above ₹500; you earn 20% of their cart value as wallet credit.
                  </p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                  <button
                    type="button"
                    onClick={handleCopy}
                    className="px-4 py-2.5 bg-maroon text-ivory rounded-lg text-xs font-sans font-semibold hover:bg-maroon/90 transition cursor-pointer"
                  >
                    {copiedCode ? "✓ Link Copied" : "Copy Referral Link"}
                  </button>
                  <a href="/referral">
                    <Button variant="secondary" className="!h-10 !text-xs">
                      Manage Code & Share →
                    </Button>
                  </a>
                </div>
              </div>

              <div className="bg-white border border-border rounded-xl p-6 space-y-4">
                <div className="flex items-center justify-between border-b border-border/60 pb-3">
                  <h3 className="font-serif text-lg text-charcoal">Store Credit Ledger</h3>
                  <span className="font-mono text-sm font-bold text-maroon">
                    Balance: ₹{walletBalance.toLocaleString("en-IN")}
                  </span>
                </div>

                {transactions.length === 0 ? (
                  <p className="text-xs font-sans text-charcoal/55 py-4 text-center">
                    No store credit transactions yet. Share your referral link to start earning 20% credit.
                  </p>
                ) : (
                  <div className="divide-y divide-border/50 text-xs font-sans">
                    {transactions.map((tx) => (
                      <div key={tx.id} className="py-3 flex items-center justify-between gap-4">
                        <div>
                          <p className="font-medium text-charcoal">{tx.description}</p>
                          <p className="text-[11px] text-charcoal/50">{tx.date}</p>
                        </div>
                        <span
                          className={`font-mono font-semibold ${
                            tx.type === "credit" ? "text-success" : "text-danger"
                          }`}
                        >
                          {tx.type === "credit" ? "+" : "-"}₹{tx.amount.toLocaleString("en-IN")}
                        </span>
                      </div>
                    ))}
                  </div>
                )}
              </div>
            </div>
          )}

          {/* ── TAB 4: PROFILE ────────────────────────────────── */}
          {activeTab === "profile" && (
            <form
              onSubmit={handleSaveProfile}
              className="max-w-xl bg-white border border-border rounded-xl p-6 space-y-4 text-xs font-sans"
            >
              <h3 className="font-serif text-xl text-charcoal">Personal Details</h3>
              {profileMessage && (
                <div className="p-3 rounded-lg bg-sand/60 border border-border text-charcoal">
                  {profileMessage}
                </div>
              )}

              <div>
                <label className="block text-charcoal/70 mb-1 font-medium">Full Name</label>
                <input
                  type="text"
                  required
                  value={fullName}
                  onChange={(e) => setFullName(e.target.value)}
                  className="w-full h-10 px-3 bg-ivory/40 border border-border rounded-lg text-charcoal focus:outline-none focus:border-maroon"
                />
              </div>

              <div>
                <label className="block text-charcoal/70 mb-1 font-medium">Email Address</label>
                <input
                  type="email"
                  disabled
                  value={activeUser.email}
                  className="w-full h-10 px-3 bg-sand/40 border border-border rounded-lg text-charcoal/60 cursor-not-allowed"
                />
              </div>

              <div>
                <label className="block text-charcoal/70 mb-1 font-medium">Phone Number</label>
                <input
                  type="tel"
                  value={phone}
                  onChange={(e) => setPhone(e.target.value)}
                  placeholder="+91 98XXXXXXXX"
                  className="w-full h-10 px-3 bg-ivory/40 border border-border rounded-lg text-charcoal focus:outline-none focus:border-maroon"
                />
              </div>

              <Button type="submit" variant="primary" className="!h-10 !text-xs" disabled={profileSaving}>
                {profileSaving ? "Saving..." : "Save Changes"}
              </Button>
            </form>
          )}
        </div>
      </div>

      <LocationPromptModal
        isOpen={locationModalOpen}
        onClose={() => {
          setLocationModalOpen(false);
          setSavedLocation(getSavedLocation());
        }}
      />
    </div>
  );
}

"use client";

import React, { useState, useEffect } from "react";
import Header from "@/components/Header";
import Footer from "@/components/Footer";
import Button from "@/components/Button";
import {
  getAuthenticatedUser,
  fetchAccountDashboard,
  AuthUser,
  DashboardWalletTransaction,
} from "@/utils/authService";
import { updateUserReferralCode } from "@/utils/referralService";

export default function ReferralPage() {
  const [user, setUser] = useState<AuthUser | null>(null);
  const [code, setCode] = useState<string>("");
  const [isEditingCode, setIsEditingCode] = useState(false);
  const [editedCode, setEditedCode] = useState("");
  const [codeError, setCodeError] = useState<string | null>(null);
  const [savingCode, setSavingCode] = useState(false);
  const [copied, setCopied] = useState(false);
  const [walletBalance, setWalletBalance] = useState(0);
  const [transactions, setTransactions] = useState<DashboardWalletTransaction[]>([]);

  useEffect(() => {
    const authUser = getAuthenticatedUser();
    if (!authUser) return;
    setUser(authUser);
    setCode(authUser.referralCode);
    setEditedCode(authUser.referralCode);
    setWalletBalance(authUser.walletBalance || 0);

    fetchAccountDashboard()
      .then((data) => {
        setUser(data.user);
        setCode(data.user.referralCode);
        setEditedCode(data.user.referralCode);
        setWalletBalance(data.metrics.walletBalance);
        setTransactions(data.walletTransactions);
      })
      .catch(() => {
        // Ignore transient fetch errors
      });
  }, []);

  const shareUrl =
    typeof window !== "undefined" && code
      ? `${window.location.origin}/?ref=${code}`
      : code
      ? `https://henleytea.com/?ref=${code}`
      : "";

  const handleCopyLink = () => {
    if (shareUrl && typeof navigator !== "undefined" && navigator.clipboard) {
      navigator.clipboard.writeText(shareUrl);
      setCopied(true);
      setTimeout(() => setCopied(false), 2500);
    }
  };

  const handleSaveCustomCode = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!editedCode.trim()) return;

    setCodeError(null);
    setSavingCode(true);
    try {
      const updated = await updateUserReferralCode(editedCode);
      setCode(updated);
      setEditedCode(updated);
      setIsEditingCode(false);
    } catch (err) {
      setCodeError(err instanceof Error ? err.message : "Could not update referral code.");
    } finally {
      setSavingCode(false);
    }
  };

  const whatsappMessage = encodeURIComponent(
    `Experience single-estate Himalayan teas and rare spices at Henley Botanical Reserve. Use my code "${code}" for flat 10% off your first order above ₹500: ${shareUrl}`
  );

  return (
    <div className="min-h-screen bg-ivory text-charcoal flex flex-col justify-between">
      <Header activePath="/referral" />

      <main className="henley-container py-12 lg:py-16 space-y-12">
        <div className="max-w-3xl mx-auto text-center space-y-4">
          <div className="inline-flex items-center gap-2 px-3.5 py-1 rounded-full bg-sand border border-border text-gold text-xs font-sans font-semibold tracking-widest uppercase">
            <span>✦ Connoisseur Circle Referral Program</span>
          </div>
          <h1 className="font-serif text-3xl sm:text-5xl text-charcoal font-normal leading-tight">
            Share the Botanical Ritual
          </h1>
          <p className="text-sm sm:text-base text-charcoal/70 max-w-xl mx-auto leading-relaxed">
            Invite friends to discover single-estate mountain harvests. They receive{" "}
            <span className="font-semibold text-maroon">flat 10% off</span> on orders above ₹500, and you earn{" "}
            <span className="font-semibold text-maroon">20% of their cart value</span> as store credit in your wallet.
          </p>
        </div>

        {!user ? (
          <div className="max-w-xl mx-auto bg-sand/40 border border-border rounded-2xl p-8 text-center space-y-4">
            <h2 className="font-serif text-2xl text-charcoal">Unlock Your Personal Referral Code</h2>
            <p className="text-xs sm:text-sm font-sans text-charcoal/65 leading-relaxed">
              Sign in or create a Henley account to generate your unique referral code, share your invitation link, and track your store credit wallet.
            </p>
            <div className="flex flex-wrap items-center justify-center gap-3 pt-2">
              <a href="/account">
                <Button variant="primary">Sign In to View Code →</Button>
              </a>
              <a href="/register">
                <Button variant="secondary">Create Account</Button>
              </a>
            </div>
          </div>
        ) : (
          <>
            <div className="max-w-2xl mx-auto bg-sand/40 border border-border rounded-2xl p-6 sm:p-8 space-y-6 shadow-xs">
              <div className="flex items-center justify-between pb-4 border-b border-border/70">
                <div>
                  <p className="text-eyebrow text-gold uppercase tracking-wider text-[11px]">
                    Your Personal Reserve Code
                  </p>
                  <h2 className="font-mono text-2xl font-bold text-maroon tracking-wider mt-0.5">
                    {code}
                  </h2>
                </div>

                <button
                  type="button"
                  onClick={() => {
                    setIsEditingCode(!isEditingCode);
                    setCodeError(null);
                  }}
                  className="text-xs font-sans font-medium text-charcoal/60 hover:text-maroon underline cursor-pointer"
                >
                  {isEditingCode ? "Cancel" : "Customize Code"}
                </button>
              </div>

              {isEditingCode && (
                <form onSubmit={handleSaveCustomCode} className="space-y-2 p-3 bg-white/70 border border-border rounded-xl">
                  <div className="flex gap-2">
                    <input
                      type="text"
                      value={editedCode}
                      onChange={(e) => setEditedCode(e.target.value.toUpperCase())}
                      placeholder="Enter custom code (e.g. HENLEY-YOURNAME)"
                      className="flex-1 px-3 py-1.5 text-xs font-mono uppercase bg-white border border-border rounded-lg text-charcoal focus:outline-none focus:border-maroon"
                    />
                    <button
                      type="submit"
                      disabled={savingCode}
                      className="px-4 py-1.5 bg-maroon text-ivory text-xs font-sans font-semibold rounded-lg hover:bg-maroon/90 disabled:opacity-50 transition cursor-pointer"
                    >
                      {savingCode ? "Saving..." : "Save"}
                    </button>
                  </div>
                  {codeError && <p className="text-[11px] text-danger">{codeError}</p>}
                </form>
              )}

              <div className="space-y-2">
                <label className="block text-xs font-sans text-charcoal/70 font-medium">
                  Shareable Invitation Link
                </label>
                <div className="flex items-stretch gap-2">
                  <input
                    type="text"
                    readOnly
                    value={shareUrl}
                    className="flex-1 px-3.5 py-2.5 bg-white border border-border rounded-xl text-xs font-mono text-charcoal/80 select-all"
                  />
                  <button
                    type="button"
                    onClick={handleCopyLink}
                    className="px-5 py-2.5 bg-maroon text-ivory rounded-xl text-xs font-sans font-semibold tracking-wide hover:bg-maroon/90 transition cursor-pointer flex-shrink-0"
                  >
                    {copied ? "Copied!" : "Copy Link"}
                  </button>
                </div>
              </div>

              <div className="pt-2">
                <a
                  href={`https://api.whatsapp.com/send?text=${whatsappMessage}`}
                  target="_blank"
                  rel="noopener noreferrer"
                  className="w-full flex items-center justify-center gap-2 py-2.5 px-4 bg-[#25D366] text-white text-xs font-sans font-semibold rounded-xl hover:bg-[#25D366]/90 transition"
                >
                  <span>Share Invitation via WhatsApp</span>
                </a>
              </div>
            </div>

            <div className="max-w-2xl mx-auto bg-white border border-border rounded-2xl p-6 sm:p-8 space-y-5">
              <div className="flex items-center justify-between border-b border-border/70 pb-4">
                <div>
                  <p className="text-[11px] uppercase tracking-wider text-gold font-semibold">
                    Store Credit Wallet
                  </p>
                  <p className="font-serif text-3xl text-maroon">
                    ₹{walletBalance.toLocaleString("en-IN")}
                  </p>
                </div>
                <a href="/shop">
                  <Button variant="secondary" className="!h-10 !text-xs">
                    Shop & Redeem →
                  </Button>
                </a>
              </div>

              {transactions.length === 0 ? (
                <p className="text-xs font-sans text-charcoal/55 text-center py-4">
                  Your store credit ledger is empty. Earn 20% credit automatically when friends complete their first order using your code.
                </p>
              ) : (
                <div className="divide-y divide-border/60 text-xs font-sans">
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
          </>
        )}
      </main>

      <Footer />
    </div>
  );
}

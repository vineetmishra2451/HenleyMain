"use client";

import React, { useState, useEffect } from "react";
import Header from "@/components/Header";
import Footer from "@/components/Footer";
import Button from "@/components/Button";
import { useCart } from "@/components/CartProvider";
import { apiFetch } from "@/utils/apiClient";
import {
  getAuthenticatedUser,
  fetchAccountDashboard,
  buildAuthenticatedBillingUrl,
} from "@/utils/authService";
import {
  getSavedLocation,
  checkPincodeAvailability,
  LocationServiceResult,
} from "@/utils/locationService";
import {
  getActiveReferralCode,
  clearActiveReferralCode,
  validateReferralCode,
  ReferralValidationResult,
  getUserReferralCode,
} from "@/utils/referralService";

interface StorefrontConfig {
  store: {
    name: string;
    currency: string;
    currency_symbol: string;
  };
  shipping: {
    free_threshold_inr: number;
    standard_rate_inr: number;
  };
  tax: {
    gst_rate_percent: number;
  };
  razorpay: {
    configured: boolean;
    mode: string;
    key_id: string | null;
    cod_enabled: boolean;
    currency: string;
    store_name: string;
  };
}

interface ConfirmedInvoice {
  id: number;
  invoiceNumber: string;
  invoiceType: string;
  grandTotal: number;
  pdfPath: string;
  printPath: string;
}

interface ConfirmedOrder {
  orderNumber: string;
  paymentId?: string;
  paymentStatus: string;
  grandTotal: number;
  invoices?: ConfirmedInvoice[];
}

interface RazorpayResponse {
  razorpay_order_id: string;
  razorpay_payment_id: string;
  razorpay_signature: string;
}

interface RazorpayInstance {
  open: () => void;
  on: (event: string, cb: (resp: { error?: { description?: string } }) => void) => void;
}

declare global {
  interface Window {
    Razorpay?: new (options: Record<string, unknown>) => RazorpayInstance;
  }
}

function loadRazorpayScript(): Promise<boolean> {
  return new Promise((resolve) => {
    if (typeof window === "undefined") {
      resolve(false);
      return;
    }
    if (window.Razorpay) {
      resolve(true);
      return;
    }
    const existing = document.querySelector<HTMLScriptElement>(
      'script[src="https://checkout.razorpay.com/v1/checkout.js"]'
    );
    if (existing) {
      existing.addEventListener("load", () => resolve(true));
      existing.addEventListener("error", () => resolve(false));
      return;
    }
    const script = document.createElement("script");
    script.src = "https://checkout.razorpay.com/v1/checkout.js";
    script.async = true;
    script.onload = () => resolve(true);
    script.onerror = () => resolve(false);
    document.body.appendChild(script);
  });
}

export default function CheckoutPage() {
  const { items, numericSubtotal, subtotal, clearCart } = useCart();

  const [config, setConfig] = useState<StorefrontConfig | null>(null);
  const [paymentMethod, setPaymentMethod] = useState<"upi" | "card" | "netbanking" | "cod">("upi");
  const [confirmedOrder, setConfirmedOrder] = useState<ConfirmedOrder | null>(null);

  // Customer & Delivery form state (no hardcoded demo values)
  const [customerName, setCustomerName] = useState("");
  const [customerEmail, setCustomerEmail] = useState("");
  const [customerPhone, setCustomerPhone] = useState("");
  const [streetAddress, setStreetAddress] = useState("");
  const [shippingCity, setShippingCity] = useState("");
  const [shippingState, setShippingState] = useState("");
  const [shippingPin, setShippingPin] = useState("");
  const [locationResult, setLocationResult] = useState<LocationServiceResult | null>(null);

  // B2B GST Invoice state
  const [isB2bPurchase, setIsB2bPurchase] = useState(false);
  const [businessName, setBusinessName] = useState("");
  const [buyerGstin, setBuyerGstin] = useState("");

  // Referral state
  const [referralInput, setReferralInput] = useState("");
  const [appliedReferral, setAppliedReferral] = useState<ReferralValidationResult | null>(null);
  const [referralError, setReferralError] = useState<string | null>(null);
  const [isApplyingReferral, setIsApplyingReferral] = useState(false);

  // Customer Wallet State (only for signed-in users with real balance)
  const [walletBalance, setWalletBalance] = useState(0);
  const [useWalletCredit, setUseWalletCredit] = useState(false);

  // Submission state
  const [isProcessing, setIsProcessing] = useState(false);
  const [checkoutError, setCheckoutError] = useState<string | null>(null);

  useEffect(() => {
    // Load live Razorpay & shipping/tax configuration from Laravel
    apiFetch<StorefrontConfig>("/api/storefront/config")
      .then((cfg) => {
        setConfig(cfg);
        if (!cfg.razorpay.configured && cfg.razorpay.cod_enabled) {
          setPaymentMethod("cod");
        }
      })
      .catch(() => {
        // Ignore transient config load errors
      });

    // Preload Razorpay script in background
    loadRazorpayScript();

    // Load saved location if user selected one in header/modal
    const loc = getSavedLocation();
    if (loc) {
      if (loc.city) setShippingCity(loc.city);
      if (loc.state) setShippingState(loc.state);
      if (loc.pincode) setShippingPin(loc.pincode);
      setLocationResult(loc);
    }

    // Load signed-in customer profile, saved address, and real wallet balance
    const authUser = getAuthenticatedUser();
    if (authUser) {
      setCustomerName(authUser.name || "");
      setCustomerEmail(authUser.email || "");
      setCustomerPhone(authUser.phone || "");
      setWalletBalance(authUser.walletBalance || 0);

      fetchAccountDashboard()
        .then((dash) => {
          setWalletBalance(dash.metrics.walletBalance || 0);
          if (dash.addresses.length > 0) {
            const def = dash.addresses[0];
            setStreetAddress((prev) => prev || def.line1);
            setShippingCity((prev) => prev || def.city);
            setShippingState((prev) => prev || def.state);
            setShippingPin((prev) => prev || def.pincode);
          }
        })
        .catch(() => {});
    }

    // Auto-apply captured referral code from ?ref=...
    const activeRef = getActiveReferralCode();
    if (activeRef && numericSubtotal > 0) {
      setReferralInput(activeRef);
      validateReferralCode(activeRef, numericSubtotal).then((res) => {
        if (res.valid) {
          setAppliedReferral(res);
        }
      });
    }
  }, [numericSubtotal]);

  const handlePinBlur = async () => {
    if (shippingPin.length === 6) {
      const res = await checkPincodeAvailability(shippingPin);
      setLocationResult(res);
      if (res.city) setShippingCity(res.city);
      if (res.state) setShippingState(res.state);
    }
  };

  const handleApplyReferral = async (e?: React.FormEvent) => {
    if (e) e.preventDefault();
    if (!referralInput.trim()) return;

    setReferralError(null);
    setIsApplyingReferral(true);
    try {
      const res = await validateReferralCode(referralInput, numericSubtotal);
      if (res.valid) {
        setAppliedReferral(res);
      } else {
        setReferralError(res.message);
        setAppliedReferral(null);
      }
    } catch {
      setReferralError("Unable to validate referral code.");
    } finally {
      setIsApplyingReferral(false);
    }
  };

  const handleRemoveReferral = () => {
    setAppliedReferral(null);
    setReferralInput("");
    setReferralError(null);
    clearActiveReferralCode();
  };

  // Calculations aligned with Admin Platform Settings
  const freeThreshold = config?.shipping.free_threshold_inr ?? 1500;
  const standardShipping = config?.shipping.standard_rate_inr ?? 90;
  const gstRate = config?.tax.gst_rate_percent ?? 5;

  const referralDiscount = appliedReferral?.valid ? appliedReferral.discountAmount : 0;
  const discountedSubtotal = Math.max(0, numericSubtotal - referralDiscount);
  const shippingCost =
    discountedSubtotal >= freeThreshold || discountedSubtotal === 0 ? 0 : standardShipping;
  const taxAmount = Math.round(discountedSubtotal * (gstRate / 100));
  const preWalletTotal = discountedSubtotal + shippingCost + taxAmount;
  const appliedWalletCredit = useWalletCredit ? Math.min(walletBalance, preWalletTotal) : 0;
  const grandTotal = Math.max(0, preWalletTotal - appliedWalletCredit);

  const razorpayConfigured = config?.razorpay.configured ?? false;
  const codEnabled = config?.razorpay.cod_enabled ?? true;
  const myCode = getUserReferralCode();

  const handlePlaceOrder = async () => {
    setCheckoutError(null);

    if (items.length === 0) {
      setCheckoutError("Your cart is empty. Please add products before checking out.");
      return;
    }
    if (!customerName.trim() || customerName.trim().length < 2) {
      setCheckoutError("Please enter your full name.");
      return;
    }
    if (!customerEmail.trim() || !/\S+@\S+\.\S+/.test(customerEmail)) {
      setCheckoutError("Please enter a valid email address for your receipt.");
      return;
    }
    if (!customerPhone.trim() || customerPhone.replace(/\D/g, "").length < 7) {
      setCheckoutError("Please enter a valid mobile number for dispatch updates.");
      return;
    }
    if (!streetAddress.trim() || streetAddress.trim().length < 4) {
      setCheckoutError("Please enter your complete street address.");
      return;
    }
    if (!shippingCity.trim()) {
      setCheckoutError("Please enter your delivery city.");
      return;
    }
    if (!/^[1-9][0-9]{5}$/.test(shippingPin)) {
      setCheckoutError("Please enter a valid 6-digit Indian PIN code.");
      return;
    }

    const cleanGstin = buyerGstin.trim().toUpperCase();
    if (isB2bPurchase) {
      if (!businessName.trim() || businessName.trim().length < 2) {
        setCheckoutError("Please enter your registered Business / Company Name for the B2B GST invoice.");
        return;
      }
      if (!/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/.test(cleanGstin)) {
        setCheckoutError("Please enter a valid 15-character Indian GSTIN (e.g. 27AABCU9603R1ZM).");
        return;
      }
    }

    // Always verify PIN code with backend right before order creation
    const pinCheck = await checkPincodeAvailability(shippingPin);
    setLocationResult(pinCheck);
    if (!pinCheck.serviceable) {
      setCheckoutError(pinCheck.message);
      return;
    }

    setIsProcessing(true);

    try {
      const lineItems = items.map((item) => {
        const unitPrice = parseFloat(item.price.replace(/[^\d.]/g, "")) || 0;
        return {
          id: item.id,
          name: item.name,
          variant: item.variant || "Standard",
          quantity: item.quantity,
          unit_price: unitPrice,
        };
      });

      const orderRes = await apiFetch<{
        success: boolean;
        requires_payment: boolean;
        order: {
          orderNumber: string;
          status: string;
          paymentStatus: string;
          grandTotal: number;
          invoices?: ConfirmedInvoice[];
        };
        razorpay: {
          key_id: string;
          order_id: string;
          amount: number;
          currency: string;
          name: string;
          description: string;
          prefill: { name: string; email: string; contact: string };
          preferred_method: string | null;
        } | null;
      }>("/api/checkout/create-order", {
        method: "POST",
        body: JSON.stringify({
          customer: {
            name: customerName.trim(),
            email: customerEmail.trim(),
            phone: customerPhone.trim(),
          },
          shipping: {
            line_1: streetAddress.trim(),
            city: shippingCity.trim(),
            state: shippingState.trim() || pinCheck.state || "India",
            pincode: shippingPin.trim(),
          },
          payment_method: paymentMethod,
          referral_code: appliedReferral?.valid ? appliedReferral.code : undefined,
          use_wallet_credit: useWalletCredit,
          b2b: isB2bPurchase
            ? {
                is_b2b: true,
                business_name: businessName.trim(),
                gstin: cleanGstin,
              }
            : { is_b2b: false },
          items: lineItems,
        }),
      });

      // Cash on Delivery or 100% Store Credit covered
      if (!orderRes.requires_payment || !orderRes.razorpay) {
        clearCart();
        clearActiveReferralCode();
        setConfirmedOrder({
          orderNumber: orderRes.order.orderNumber,
          paymentStatus: orderRes.order.paymentStatus,
          grandTotal: orderRes.order.grandTotal,
          invoices: orderRes.order.invoices,
        });
        setIsProcessing(false);
        return;
      }

      // Online payment via Razorpay Checkout JS
      const loaded = await loadRazorpayScript();
      if (!loaded || !window.Razorpay) {
        throw new Error(
          "Unable to load Razorpay Checkout SDK. Please check your internet connection and try again."
        );
      }

      const rzpData = orderRes.razorpay;
      const orderNumber = orderRes.order.orderNumber;

      const rzp = new window.Razorpay({
        key: rzpData.key_id,
        amount: rzpData.amount,
        currency: rzpData.currency,
        name: rzpData.name,
        description: rzpData.description,
        order_id: rzpData.order_id,
        prefill: rzpData.prefill,
        theme: { color: "#4B1421" },
        handler: async (response: RazorpayResponse) => {
          try {
            const verifyRes = await apiFetch<{
              success: boolean;
              order: {
                orderNumber: string;
                paymentId: string;
                paymentStatus: string;
                grandTotal: number;
                invoices?: ConfirmedInvoice[];
              };
            }>("/api/checkout/verify-payment", {
              method: "POST",
              body: JSON.stringify({
                order_number: orderNumber,
                razorpay_order_id: response.razorpay_order_id,
                razorpay_payment_id: response.razorpay_payment_id,
                razorpay_signature: response.razorpay_signature,
              }),
            });

            clearCart();
            clearActiveReferralCode();
            setConfirmedOrder({
              orderNumber: verifyRes.order.orderNumber,
              paymentId: verifyRes.order.paymentId,
              paymentStatus: verifyRes.order.paymentStatus,
              grandTotal: verifyRes.order.grandTotal,
              invoices: verifyRes.order.invoices,
            });
          } catch (verifyErr) {
            setCheckoutError(
              verifyErr instanceof Error
                ? verifyErr.message
                : "Payment verification failed. Please contact support with your payment ID."
            );
          } finally {
            setIsProcessing(false);
          }
        },
        modal: {
          ondismiss: () => {
            apiFetch("/api/checkout/payment-failed", {
              method: "POST",
              body: JSON.stringify({
                order_number: orderNumber,
                razorpay_order_id: rzpData.order_id,
                reason: "Checkout closed by customer",
              }),
            }).catch(() => {});
            setCheckoutError("Payment window closed before completion. You can retry anytime.");
            setIsProcessing(false);
          },
        },
      });

      rzp.on("payment.failed", (resp) => {
        const desc = resp.error?.description || "Payment was declined by your bank or UPI app.";
        apiFetch("/api/checkout/payment-failed", {
          method: "POST",
          body: JSON.stringify({
            order_number: orderNumber,
            razorpay_order_id: rzpData.order_id,
            reason: desc,
          }),
        }).catch(() => {});
        setCheckoutError(desc);
        setIsProcessing(false);
      });

      rzp.open();
    } catch (err) {
      setCheckoutError(
        err instanceof Error ? err.message : "Unable to process checkout. Please try again."
      );
      setIsProcessing(false);
    }
  };

  if (confirmedOrder) {
    const shareUrl =
      typeof window !== "undefined" && myCode
        ? `${window.location.origin}/?ref=${myCode}`
        : "";
    const whatsappShare = encodeURIComponent(
      `I just ordered single-estate botanicals from Henley. Use my code "${myCode}" for flat 10% off your first order above ₹500: ${shareUrl}`
    );

    return (
      <div className="min-h-screen bg-ivory text-charcoal flex flex-col justify-between">
        <Header activePath="/checkout" />
        <main className="henley-container py-16 text-center max-w-xl mx-auto space-y-6">
          <div className="w-16 h-16 bg-success/15 text-success rounded-full flex items-center justify-center mx-auto">
            <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5">
              <path d="M20 6L9 17l-5-5" />
            </svg>
          </div>
          <p className="text-eyebrow text-gold tracking-widest uppercase">Order Confirmed</p>
          <h1 className="font-serif text-3xl sm:text-4xl text-charcoal">
            Your Ritual Has Commenced
          </h1>
          <p className="text-sm text-charcoal/70 leading-relaxed">
            Consignment order{" "}
            <span className="font-mono font-bold text-maroon">{confirmedOrder.orderNumber}</span>{" "}
            has been recorded for dispatch. A copy of your GST Tax Invoice is emailed to your address and available under{" "}
            <a href="/account" className="underline text-maroon font-medium">
              My Orders
            </a>
            .
            {confirmedOrder.paymentId && (
              <>
                <br />
                Razorpay Payment ID:{" "}
                <span className="font-mono font-semibold text-charcoal">
                  {confirmedOrder.paymentId}
                </span>
              </>
            )}
          </p>

          {confirmedOrder.invoices && confirmedOrder.invoices.length > 0 && (
            <div className="p-5 bg-white border border-border rounded-2xl text-left space-y-3">
              <p className="text-xs font-sans font-semibold uppercase tracking-wider text-maroon">
                GST Tax Invoice Ready
              </p>
              <div className="space-y-2.5">
                {confirmedOrder.invoices.map((inv) => (
                  <div
                    key={inv.id}
                    className="flex flex-wrap items-center justify-between gap-2 p-3 rounded-xl bg-sand/30 border border-border/70 text-xs font-sans"
                  >
                    <div>
                      <p className="font-mono font-bold text-charcoal">{inv.invoiceNumber}</p>
                      <p className="text-[11px] text-charcoal/60">
                        {inv.invoiceType.toUpperCase()} GST Invoice · ₹{inv.grandTotal.toLocaleString("en-IN")}
                      </p>
                    </div>
                    <div className="flex items-center gap-2">
                      <a
                        href={buildAuthenticatedBillingUrl(inv.printPath)}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="px-3 py-1.5 rounded-lg border border-border bg-white text-charcoal hover:border-maroon hover:text-maroon font-medium transition"
                      >
                        View Invoice
                      </a>
                      <a
                        href={buildAuthenticatedBillingUrl(inv.pdfPath)}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="px-3 py-1.5 rounded-lg bg-maroon text-ivory hover:bg-maroon/90 font-medium transition"
                      >
                        Download PDF
                      </a>
                    </div>
                  </div>
                ))}
              </div>
            </div>
          )}

          {myCode && (
            <div className="p-6 bg-sand/50 border border-border rounded-2xl text-left space-y-3">
              <h3 className="font-serif text-lg text-charcoal">
                Earn 20% on Your Friends&apos; Orders
              </h3>
              <p className="text-xs text-charcoal/70 leading-relaxed">
                Share your personal code{" "}
                <span className="font-mono font-bold text-maroon">{myCode}</span> with friends for
                10% off orders above ₹500 and earn 20% store credit!
              </p>
              <a
                href={`https://api.whatsapp.com/send?text=${whatsappShare}`}
                target="_blank"
                rel="noopener noreferrer"
                className="inline-flex items-center justify-center gap-1.5 py-2 px-4 bg-[#25D366] text-white text-xs font-sans font-semibold rounded-lg hover:bg-[#25D366]/90 transition"
              >
                Share on WhatsApp
              </a>
            </div>
          )}

          <div className="pt-4 flex flex-wrap items-center justify-center gap-4">
            <a href={`/track-order?order=${encodeURIComponent(confirmedOrder.orderNumber)}`}>
              <Button variant="primary">Track Consignment →</Button>
            </a>
            <a href="/shop">
              <Button variant="secondary">Return to Shop</Button>
            </a>
          </div>
        </main>
        <Footer />
      </div>
    );
  }

  return (
    <div className="min-h-screen bg-ivory text-charcoal flex flex-col justify-between">
      <Header activePath="/checkout" />

      <main className="henley-container py-10 lg:py-16">
        <div className="max-w-4xl mx-auto space-y-8">
          <div className="border-b border-border/80 pb-6">
            <p className="text-eyebrow text-gold tracking-widest uppercase">
              Secure Checkout
            </p>
            <h1 className="font-serif text-3xl sm:text-4xl text-charcoal mt-1">
              Complete Your Order
            </h1>
            <p className="text-xs text-charcoal/60 mt-1">
              Single-origin botanical harvests packed fresh at our fulfilment vault.
            </p>
          </div>

          {items.length === 0 ? (
            <div className="bg-sand/40 border border-border rounded-2xl p-12 text-center space-y-4">
              <h2 className="font-serif text-2xl text-charcoal">Your shopping bag is empty</h2>
              <p className="text-xs sm:text-sm text-charcoal/65 max-w-md mx-auto">
                Add single-estate teas, organic whole spices, or artisanal flours to your bag before proceeding to checkout.
              </p>
              <a href="/shop" className="inline-block pt-2">
                <Button variant="primary">Explore Botanical Collection →</Button>
              </a>
            </div>
          ) : (
            <div className="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-12">
              {/* Left: Shipping Details & Payment */}
              <div className="lg:col-span-7 space-y-6">
                <div className="bg-sand/40 border border-border rounded-xl p-6 space-y-4">
                  <div className="flex items-center justify-between">
                    <h2 className="font-serif text-lg text-charcoal">1. Delivery Destination</h2>
                    {locationResult?.serviceable && (
                      <span className="text-[11px] font-sans font-medium text-success flex items-center gap-1">
                        <span>✓</span>
                        <span>
                          {locationResult.expressAvailable ? "24–48h Express Air" : "3–5 Days Courier"}
                        </span>
                      </span>
                    )}
                  </div>

                  <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs font-sans">
                    <div>
                      <label className="block text-charcoal/70 mb-1 font-medium">Full Name *</label>
                      <input
                        type="text"
                        required
                        value={customerName}
                        onChange={(e) => setCustomerName(e.target.value)}
                        placeholder="Recipient full name"
                        className="w-full h-10 px-3 bg-white border border-border rounded-lg text-charcoal placeholder:text-charcoal/35 focus:outline-none focus:border-maroon"
                      />
                    </div>
                    <div>
                      <label className="block text-charcoal/70 mb-1 font-medium">Email Address *</label>
                      <input
                        type="email"
                        required
                        value={customerEmail}
                        onChange={(e) => setCustomerEmail(e.target.value)}
                        placeholder="name@example.com"
                        className="w-full h-10 px-3 bg-white border border-border rounded-lg text-charcoal placeholder:text-charcoal/35 focus:outline-none focus:border-maroon"
                      />
                    </div>
                    <div className="sm:col-span-2">
                      <label className="block text-charcoal/70 mb-1 font-medium">
                        Mobile Phone (WhatsApp dispatch updates) *
                      </label>
                      <input
                        type="tel"
                        required
                        value={customerPhone}
                        onChange={(e) => setCustomerPhone(e.target.value)}
                        placeholder="+91 98XXXXXXXX"
                        className="w-full h-10 px-3 bg-white border border-border rounded-lg text-charcoal placeholder:text-charcoal/35 focus:outline-none focus:border-maroon"
                      />
                    </div>
                    <div className="sm:col-span-2">
                      <label className="block text-charcoal/70 mb-1 font-medium">Street Address *</label>
                      <input
                        type="text"
                        required
                        value={streetAddress}
                        onChange={(e) => setStreetAddress(e.target.value)}
                        placeholder="House / Flat, Building, Street, Locality"
                        className="w-full h-10 px-3 bg-white border border-border rounded-lg text-charcoal placeholder:text-charcoal/35 focus:outline-none focus:border-maroon"
                      />
                    </div>
                    <div>
                      <label className="block text-charcoal/70 mb-1 font-medium">City *</label>
                      <input
                        type="text"
                        required
                        value={shippingCity}
                        onChange={(e) => setShippingCity(e.target.value)}
                        placeholder="City"
                        className="w-full h-10 px-3 bg-white border border-border rounded-lg text-charcoal placeholder:text-charcoal/35 focus:outline-none focus:border-maroon"
                      />
                    </div>
                    <div>
                      <label className="block text-charcoal/70 mb-1 font-medium">State (for GST)</label>
                      <input
                        type="text"
                        value={shippingState}
                        onChange={(e) => setShippingState(e.target.value)}
                        placeholder="e.g. West Bengal, Maharashtra"
                        className="w-full h-10 px-3 bg-white border border-border rounded-lg text-charcoal placeholder:text-charcoal/35 focus:outline-none focus:border-maroon"
                      />
                    </div>
                    <div className="sm:col-span-2">
                      <label className="block text-charcoal/70 mb-1 font-medium">PIN Code *</label>
                      <input
                        type="text"
                        required
                        maxLength={6}
                        value={shippingPin}
                        onChange={(e) => setShippingPin(e.target.value.replace(/\D/g, ""))}
                        onBlur={handlePinBlur}
                        placeholder="6-digit PIN"
                        className="w-full h-10 px-3 bg-white border border-border rounded-lg font-mono text-charcoal placeholder:text-charcoal/35 focus:outline-none focus:border-maroon"
                      />
                    </div>
                  </div>

                  {/* B2B GSTIN Billing Option */}
                  <div className="pt-3 border-t border-border/70 space-y-3">
                    <label className="flex items-start gap-2.5 cursor-pointer text-xs font-sans">
                      <input
                        type="checkbox"
                        checked={isB2bPurchase}
                        onChange={(e) => setIsB2bPurchase(e.target.checked)}
                        className="mt-0.5 rounded border-border text-maroon focus:ring-maroon"
                      />
                      <span>
                        <span className="font-semibold text-charcoal block">
                          Buying for a business? Add GSTIN for a B2B Tax Invoice
                        </span>
                        <span className="text-[11px] text-charcoal/60">
                          Claim Input Tax Credit (ITC) with a GST-compliant B2B invoice carrying your registered business name and GSTIN.
                        </span>
                      </span>
                    </label>

                    {isB2bPurchase && (
                      <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 p-3.5 bg-white border border-border/80 rounded-xl text-xs font-sans">
                        <div>
                          <label className="block text-charcoal/70 mb-1 font-medium">
                            Business / Company Legal Name *
                          </label>
                          <input
                            type="text"
                            required={isB2bPurchase}
                            value={businessName}
                            onChange={(e) => setBusinessName(e.target.value)}
                            placeholder="e.g. Acme Hospitality Pvt. Ltd."
                            className="w-full h-10 px-3 bg-ivory/40 border border-border rounded-lg text-charcoal placeholder:text-charcoal/35 focus:outline-none focus:border-maroon"
                          />
                        </div>
                        <div>
                          <label className="block text-charcoal/70 mb-1 font-medium">
                            15-Digit GSTIN *
                          </label>
                          <input
                            type="text"
                            required={isB2bPurchase}
                            maxLength={15}
                            value={buyerGstin}
                            onChange={(e) =>
                              setBuyerGstin(e.target.value.toUpperCase().replace(/[^0-9A-Z]/g, ""))
                            }
                            placeholder="27AABCU9603R1ZM"
                            className="w-full h-10 px-3 bg-ivory/40 border border-border rounded-lg font-mono uppercase text-charcoal placeholder:text-charcoal/35 focus:outline-none focus:border-maroon"
                          />
                        </div>
                      </div>
                    )}
                  </div>

                  {locationResult && !locationResult.serviceable && (
                    <div className="p-3 bg-danger/10 border border-danger/30 rounded-lg text-xs text-danger font-sans">
                      {locationResult.message}
                    </div>
                  )}
                </div>

                {/* Payment Method */}
                <div className="bg-sand/40 border border-border rounded-xl p-6 space-y-4">
                  <div className="flex items-center justify-between gap-2">
                    <h2 className="font-serif text-lg text-charcoal">2. Payment Method</h2>
                    <span className="text-[10px] font-mono uppercase px-2.5 py-1 rounded-full bg-white border border-border text-charcoal/70">
                      {razorpayConfigured
                        ? config?.razorpay.mode === "test"
                          ? "Razorpay Test Mode"
                          : "Secured by Razorpay"
                        : "Razorpay Keys Pending"}
                    </span>
                  </div>

                  {!razorpayConfigured && (
                    <div className="p-3 rounded-lg bg-warning/10 border border-warning/30 text-xs font-sans text-charcoal/80">
                      Online payment (Razorpay) requires API keys in{" "}
                      <strong>Admin Panel → Platform Settings → Payment</strong>. Cash on Delivery remains available if enabled.
                    </div>
                  )}

                  <div className="space-y-2.5">
                    {[
                      {
                        id: "upi" as const,
                        label: "UPI via Razorpay (Google Pay / PhonePe / Paytm / BHIM)",
                        badge: "Fastest",
                        disabled: !razorpayConfigured,
                      },
                      {
                        id: "card" as const,
                        label: "Credit / Debit Card via Razorpay (Visa, Mastercard, RuPay)",
                        badge: "Instant",
                        disabled: !razorpayConfigured,
                      },
                      {
                        id: "netbanking" as const,
                        label: "NetBanking & Wallets via Razorpay",
                        disabled: !razorpayConfigured,
                      },
                      {
                        id: "cod" as const,
                        label: "Cash on Delivery (Pay upon delivery)",
                        disabled:
                          !codEnabled || Boolean(locationResult && !locationResult.codAvailable),
                      },
                    ].map((method) => (
                      <label
                        key={method.id}
                        className={`
                          flex items-center justify-between p-3.5 rounded-lg border text-xs font-sans transition-all
                          ${method.disabled ? "opacity-50 cursor-not-allowed bg-sand/20" : "cursor-pointer"}
                          ${
                            paymentMethod === method.id
                              ? "bg-white border-maroon shadow-xs ring-1 ring-maroon"
                              : "bg-white/60 border-border hover:bg-white"
                          }
                        `}
                      >
                        <div className="flex items-center gap-3">
                          <input
                            type="radio"
                            name="payment"
                            disabled={method.disabled}
                            checked={paymentMethod === method.id}
                            onChange={() => setPaymentMethod(method.id)}
                            className="text-maroon focus:ring-maroon"
                          />
                          <span className="font-medium text-charcoal">{method.label}</span>
                        </div>
                        {method.badge && (
                          <span className="text-[10px] uppercase font-mono px-2 py-0.5 rounded-full bg-sand text-gold font-semibold">
                            {method.badge}
                          </span>
                        )}
                      </label>
                    ))}
                  </div>
                </div>
              </div>

              {/* Right: Summary */}
              <div className="lg:col-span-5 space-y-6">
                <div className="bg-sand/60 border border-border rounded-xl p-6 space-y-5">
                  <h2 className="font-serif text-xl text-charcoal pb-3 border-b border-border">
                    Order Overview
                  </h2>

                  <div className="divide-y divide-border/60 max-h-60 overflow-y-auto text-xs">
                    {items.map((item) => (
                      <div key={`${item.id}-${item.variant}`} className="py-2.5 flex items-center justify-between">
                        <div>
                          <p className="font-medium text-charcoal">{item.name}</p>
                          <p className="text-[11px] text-charcoal/60">
                            {item.variant} × {item.quantity}
                          </p>
                        </div>
                        <span className="font-mono text-charcoal font-semibold">{item.price}</span>
                      </div>
                    ))}
                  </div>

                  {/* Referral Code Box */}
                  <div className="p-3.5 bg-white/80 border border-border/80 rounded-xl space-y-2 text-xs font-sans">
                    <div className="flex items-center justify-between">
                      <span className="font-semibold text-charcoal">Have a Referral Code?</span>
                      <span className="text-[10px] text-gold font-semibold uppercase tracking-wider">
                        Flat 10% Off
                      </span>
                    </div>

                    {appliedReferral ? (
                      <div className="p-2.5 bg-success/10 border border-success/30 rounded-lg flex items-center justify-between">
                        <div>
                          <p className="font-semibold text-success">
                            Code &ldquo;{appliedReferral.code}&rdquo; Applied
                          </p>
                          <p className="text-[11px] text-charcoal/70">
                            10% discount (-₹{appliedReferral.discountAmount})
                          </p>
                        </div>
                        <button
                          type="button"
                          onClick={handleRemoveReferral}
                          className="text-xs text-charcoal/50 hover:text-danger underline ml-2 cursor-pointer"
                        >
                          Remove
                        </button>
                      </div>
                    ) : (
                      <form onSubmit={handleApplyReferral} className="flex gap-2">
                        <input
                          type="text"
                          value={referralInput}
                          onChange={(e) => setReferralInput(e.target.value.toUpperCase())}
                          placeholder="Enter referral code"
                          className="flex-1 px-3 py-1.5 bg-white border border-border rounded-lg uppercase font-mono text-xs text-charcoal placeholder:text-charcoal/40 focus:outline-none focus:border-maroon"
                        />
                        <button
                          type="submit"
                          disabled={isApplyingReferral || !referralInput}
                          className="px-3 py-1.5 bg-maroon text-ivory rounded-lg text-xs font-semibold hover:bg-maroon/90 disabled:opacity-50 transition cursor-pointer"
                        >
                          {isApplyingReferral ? "..." : "Apply"}
                        </button>
                      </form>
                    )}

                    {referralError && <p className="text-[11px] text-danger">{referralError}</p>}
                  </div>

                  {/* Customer Store Credit Wallet Option (only when authenticated user has > ₹0 balance) */}
                  {walletBalance > 0 && (
                    <div className="p-3.5 bg-sand/40 border border-border/80 rounded-xl text-xs font-sans">
                      <label className="flex items-center justify-between cursor-pointer">
                        <div className="flex items-center gap-2">
                          <input
                            type="checkbox"
                            checked={useWalletCredit}
                            onChange={(e) => setUseWalletCredit(e.target.checked)}
                            className="rounded text-maroon focus:ring-maroon"
                          />
                          <span className="font-semibold text-charcoal">Use Store Credit Wallet</span>
                        </div>
                        <span className="font-mono font-bold text-maroon">
                          ₹{walletBalance.toLocaleString("en-IN")}
                        </span>
                      </label>
                    </div>
                  )}

                  {/* Cost Breakdown */}
                  <div className="space-y-2 pt-3 border-t border-border text-xs font-sans">
                    <div className="flex justify-between text-charcoal/70">
                      <span>Subtotal</span>
                      <span className="font-mono">
                        {subtotal || `₹${numericSubtotal.toLocaleString("en-IN")}`}
                      </span>
                    </div>

                    {referralDiscount > 0 && (
                      <div className="flex justify-between text-success font-medium">
                        <span>Referral Discount (10%)</span>
                        <span className="font-mono">-₹{referralDiscount.toLocaleString("en-IN")}</span>
                      </div>
                    )}

                    <div className="flex justify-between text-charcoal/70">
                      <span>Shipping</span>
                      <span className="font-mono">
                        {shippingCost === 0 ? "FREE" : `₹${shippingCost}`}
                      </span>
                    </div>

                    <div className="flex justify-between text-charcoal/70">
                      <span>Estimated GST ({gstRate}%)</span>
                      <span className="font-mono">₹{taxAmount.toLocaleString("en-IN")}</span>
                    </div>

                    {appliedWalletCredit > 0 && (
                      <div className="flex justify-between text-maroon font-medium">
                        <span>Store Credit Applied</span>
                        <span className="font-mono">
                          -₹{appliedWalletCredit.toLocaleString("en-IN")}
                        </span>
                      </div>
                    )}

                    <div className="flex justify-between text-sm font-semibold text-charcoal pt-2 border-t border-border/60">
                      <span>Total Amount</span>
                      <span className="font-serif text-lg text-maroon">
                        ₹{grandTotal.toLocaleString("en-IN")}
                      </span>
                    </div>
                  </div>

                  {checkoutError && (
                    <div className="p-3 rounded-lg bg-danger/10 border border-danger/30 text-xs font-sans text-danger">
                      {checkoutError}
                    </div>
                  )}

                  <Button
                    variant="primary"
                    className="w-full !h-12 !text-xs !tracking-wider"
                    disabled={isProcessing || (locationResult !== null && !locationResult.serviceable)}
                    onClick={handlePlaceOrder}
                  >
                    {isProcessing
                      ? "Processing Order..."
                      : paymentMethod === "cod"
                      ? `Place COD Order · ₹${grandTotal.toLocaleString("en-IN")}`
                      : `Pay ₹${grandTotal.toLocaleString("en-IN")} with Razorpay`}
                  </Button>

                  <p className="text-[11px] text-center text-charcoal/50">
                    🔒 256-bit Encrypted Payment · Verified via Razorpay HMAC-SHA256
                  </p>
                </div>
              </div>
            </div>
          )}
        </div>
      </main>

      <Footer />
    </div>
  );
}

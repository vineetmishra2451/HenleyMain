"use client";

import React, { useState, useEffect, useCallback } from "react";
import Button from "../Button";
import { apiFetch } from "@/utils/apiClient";

interface TrackedOrder {
  orderNumber: string;
  status: string;
  statusLabel: string;
  paymentStatus: string;
  paymentStatusLabel: string;
  paymentGateway: string | null;
  placedAt: string;
  subtotal: number;
  discountAmount: number;
  shippingAmount: number;
  taxAmount: number;
  grandTotal: number;
  shippingAddress: {
    recipient_name?: string;
    line_1?: string;
    city?: string;
    state?: string;
    pincode?: string;
    delivery_estimate?: string;
  };
  shipment: {
    shipmentNumber: string;
    courierName: string;
    trackingNumber: string;
    trackingUrl: string | null;
    status: string;
    shippedAt: string | null;
    deliveredAt: string | null;
  } | null;
  items: {
    id: string;
    name: string;
    variant: string;
    quantity: number;
    unitPrice: number;
    lineTotal: number;
  }[];
}

const STATUS_STEPS = [
  { key: "pending", label: "Order Received" },
  { key: "confirmed", label: "Confirmed" },
  { key: "processing", label: "Blending & Packing" },
  { key: "shipped", label: "Dispatched" },
  { key: "delivered", label: "Delivered" },
];

export default function TrackOrderPage() {
  const [orderNumber, setOrderNumber] = useState("");
  const [contactInfo, setContactInfo] = useState("");
  const [isSearching, setIsSearching] = useState(false);
  const [trackedOrder, setTrackedOrder] = useState<TrackedOrder | null>(null);
  const [errorMessage, setErrorMessage] = useState<string | null>(null);

  const performLookup = useCallback(async (orderNo: string, contact: string) => {
    const cleanOrder = orderNo.trim().toUpperCase();
    if (!cleanOrder) return;

    setIsSearching(true);
    setErrorMessage(null);
    setTrackedOrder(null);

    try {
      const qs = new URLSearchParams({ order_number: cleanOrder });
      if (contact.trim()) qs.set("contact", contact.trim());
      const res = await apiFetch<{ success: boolean; order: TrackedOrder }>(
        `/api/orders/track?${qs.toString()}`
      );
      setTrackedOrder(res.order);
    } catch (err) {
      setErrorMessage(
        err instanceof Error
          ? err.message
          : "We could not find an order matching those details."
      );
    } finally {
      setIsSearching(false);
    }
  }, []);

  useEffect(() => {
    if (typeof window === "undefined") return;
    const params = new URLSearchParams(window.location.search);
    const queryOrder = params.get("order");
    if (queryOrder) {
      setOrderNumber(queryOrder);
      performLookup(queryOrder, "");
    }
  }, [performLookup]);

  const handleTrack = (e: React.FormEvent) => {
    e.preventDefault();
    performLookup(orderNumber, contactInfo);
  };

  const currentStepIndex = trackedOrder
    ? Math.max(
        0,
        STATUS_STEPS.findIndex((s) => s.key === trackedOrder.status)
      )
    : -1;

  return (
    <div className="bg-ivory min-h-screen">
      <div className="henley-container pt-6 pb-2">
        <nav
          aria-label="Breadcrumbs"
          className="flex items-center gap-2 text-xs font-sans text-charcoal/50"
        >
          <a href="/" className="hover:text-maroon transition-colors">
            Home
          </a>
          <span className="text-charcoal/30">/</span>
          <span className="text-charcoal font-medium">Track Order</span>
        </nav>
      </div>

      <header className="henley-container py-8 lg:py-12 border-b border-border/80 text-center max-w-2xl mx-auto space-y-2">
        <p className="text-eyebrow text-gold font-medium tracking-[0.14em]">
          Consignment Tracking
        </p>
        <h1 className="font-serif text-3xl sm:text-4xl text-charcoal font-normal">
          Track Your Botanical Consignment
        </h1>
        <p className="text-xs sm:text-sm text-charcoal/65 leading-relaxed">
          Enter your Henley order number to check live packing, payment, and courier status.
        </p>
      </header>

      <div className="henley-container py-8 lg:py-14 max-w-4xl mx-auto space-y-8">
        <div className="bg-white rounded-2xl border border-border p-6 sm:p-8 shadow-subtle space-y-4">
          <div className="border-b border-border/60 pb-3">
            <h2 className="font-sans font-semibold text-xs tracking-[0.12em] uppercase text-charcoal">
              Consignment Lookup
            </h2>
          </div>

          <form onSubmit={handleTrack} className="grid grid-cols-1 sm:grid-cols-12 gap-3 pt-1">
            <div className="sm:col-span-5 space-y-1">
              <label className="block text-[11px] font-sans font-medium text-charcoal/70 uppercase tracking-wider">
                Order Number
              </label>
              <input
                type="text"
                value={orderNumber}
                onChange={(e) => setOrderNumber(e.target.value.toUpperCase())}
                placeholder="Enter order number (e.g. HNL-2026-XXXXXX)"
                className="w-full px-3.5 py-2.5 text-xs font-mono rounded-lg border border-border bg-white text-charcoal placeholder:text-charcoal/35 focus:outline-none focus:border-maroon"
                required
              />
            </div>

            <div className="sm:col-span-4 space-y-1">
              <label className="block text-[11px] font-sans font-medium text-charcoal/70 uppercase tracking-wider">
                Email or Phone (Optional)
              </label>
              <input
                type="text"
                value={contactInfo}
                onChange={(e) => setContactInfo(e.target.value)}
                placeholder="Email or mobile used at checkout"
                className="w-full px-3.5 py-2.5 text-xs font-sans rounded-lg border border-border bg-white text-charcoal placeholder:text-charcoal/35 focus:outline-none focus:border-maroon"
              />
            </div>

            <div className="sm:col-span-3 flex items-end">
              <Button
                type="submit"
                variant="primary"
                className="w-full !h-[42px] !text-xs"
                disabled={isSearching}
              >
                {isSearching ? "Searching..." : "Track Order"}
              </Button>
            </div>
          </form>

          {errorMessage && (
            <div className="p-3.5 rounded-xl bg-danger/10 border border-danger/30 text-xs font-sans text-danger">
              {errorMessage}
            </div>
          )}
        </div>

        {trackedOrder && (
          <div className="bg-white rounded-2xl border border-border p-6 sm:p-8 shadow-subtle space-y-8">
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-5 border-b border-border/70">
              <div>
                <p className="text-[11px] uppercase tracking-wider text-gold font-semibold">
                  Order Reference
                </p>
                <h2 className="font-mono text-xl font-bold text-maroon">
                  {trackedOrder.orderNumber}
                </h2>
                <p className="text-xs text-charcoal/60 mt-0.5">
                  Placed {trackedOrder.placedAt} · Payment: {trackedOrder.paymentStatusLabel}
                </p>
              </div>
              <span className="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full bg-sand text-charcoal text-xs font-sans font-semibold self-start sm:self-auto">
                <span className="w-2 h-2 rounded-full bg-maroon" />
                <span>{trackedOrder.statusLabel}</span>
              </span>
            </div>

            {/* Progress Steps */}
            {trackedOrder.status !== "cancelled" && trackedOrder.status !== "refunded" && (
              <div className="grid grid-cols-2 sm:grid-cols-5 gap-3">
                {STATUS_STEPS.map((step, idx) => {
                  const done = idx <= currentStepIndex;
                  return (
                    <div
                      key={step.key}
                      className={`p-3 rounded-xl border text-center space-y-1 ${
                        done
                          ? "bg-maroon/5 border-maroon/40 text-maroon"
                          : "bg-sand/20 border-border text-charcoal/45"
                      }`}
                    >
                      <div className="text-xs font-mono font-bold">0{idx + 1}</div>
                      <div className="text-[11px] font-sans font-semibold">{step.label}</div>
                    </div>
                  );
                })}
              </div>
            )}

            {/* Shipment Details */}
            {trackedOrder.shipment && (
              <div className="p-4 rounded-xl bg-sand/30 border border-border flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs font-sans">
                <div className="space-y-0.5">
                  <p className="font-semibold text-charcoal">
                    Courier: {trackedOrder.shipment.courierName}
                  </p>
                  <p className="text-charcoal/70 font-mono">
                    AWB / Tracking: {trackedOrder.shipment.trackingNumber}
                  </p>
                </div>
                {trackedOrder.shipment.trackingUrl && (
                  <a
                    href={trackedOrder.shipment.trackingUrl}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="text-maroon font-semibold hover:underline"
                  >
                    Open Courier Tracking →
                  </a>
                )}
              </div>
            )}

            {/* Items & Summary */}
            <div className="grid grid-cols-1 md:grid-cols-12 gap-6">
              <div className="md:col-span-7 space-y-3">
                <h3 className="text-xs font-sans font-semibold uppercase tracking-wider text-charcoal/70">
                  Items in Consignment
                </h3>
                <div className="divide-y divide-border/60 text-xs font-sans">
                  {trackedOrder.items.map((item) => (
                    <div key={item.id} className="py-2.5 flex items-center justify-between">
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
              </div>

              <div className="md:col-span-5 bg-sand/30 border border-border rounded-xl p-4 space-y-3 text-xs font-sans">
                <h3 className="font-semibold uppercase tracking-wider text-charcoal/70 text-[11px]">
                  Delivery Destination
                </h3>
                <div className="text-charcoal/80 space-y-0.5">
                  <p className="font-semibold text-charcoal">
                    {trackedOrder.shippingAddress.recipient_name}
                  </p>
                  <p>{trackedOrder.shippingAddress.line_1}</p>
                  <p>
                    {trackedOrder.shippingAddress.city}, {trackedOrder.shippingAddress.state} —{" "}
                    {trackedOrder.shippingAddress.pincode}
                  </p>
                </div>
                <div className="pt-3 border-t border-border/60 flex items-center justify-between font-semibold">
                  <span>Order Total</span>
                  <span className="font-serif text-base text-maroon">
                    ₹{trackedOrder.grandTotal.toLocaleString("en-IN")}
                  </span>
                </div>
              </div>
            </div>
          </div>
        )}
      </div>
    </div>
  );
}

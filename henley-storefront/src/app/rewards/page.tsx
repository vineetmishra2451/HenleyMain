"use client";

import React, { useEffect, useState } from "react";
import Header from "@/components/Header";
import Footer from "@/components/Footer";
import Button from "@/components/Button";
import { API_BASE_URL } from "@/utils/apiClient";
import {
  fetchRewardsCatalog,
  RewardGiftItem,
  RewardPackRuleItem,
} from "@/utils/rewardService";

const FALLBACK_PACK_RULES: RewardPackRuleItem[] = [
  { packLabel: "100g", weightGrams: 100, customerPoints: 3, customerRupeeValue: 1, distributorPurchasePoints: 3, distributorSalePoints: 2, distributorTotalPoints: 5 },
  { packLabel: "200g", weightGrams: 200, customerPoints: 9, customerRupeeValue: 3, distributorPurchasePoints: 15, distributorSalePoints: 10, distributorTotalPoints: 25 },
  { packLabel: "300g", weightGrams: 300, customerPoints: 15, customerRupeeValue: 5, distributorPurchasePoints: 15, distributorSalePoints: 10, distributorTotalPoints: 25 },
  { packLabel: "400g", weightGrams: 400, customerPoints: 21, customerRupeeValue: 7, distributorPurchasePoints: 27, distributorSalePoints: 18, distributorTotalPoints: 45 },
  { packLabel: "600g", weightGrams: 600, customerPoints: 33, customerRupeeValue: 11, distributorPurchasePoints: 39, distributorSalePoints: 26, distributorTotalPoints: 65 },
  { packLabel: "1kg", weightGrams: 1000, customerPoints: 60, customerRupeeValue: 20, distributorPurchasePoints: 60, distributorSalePoints: 40, distributorTotalPoints: 100 },
];

const FALLBACK_CUSTOMER_GIFTS: RewardGiftItem[] = [
  { id: 1, title: "Premium Tea Cup Set", subtitle: "Fine porcelain tea cup & saucer set", category: "Tableware", iconEmoji: "☕", pointsRequired: 900, estimatedValueInr: 300, inStock: true },
  { id: 2, title: "Electric Kettle", subtitle: "Stainless steel rapid-boil tea kettle", category: "Appliances", iconEmoji: "🫖", pointsRequired: 1800, estimatedValueInr: 600, inStock: true },
  { id: 3, title: "Non-Stick Cookware Set", subtitle: "Premium multi-piece cookware set", category: "Kitchen", iconEmoji: "🍳", pointsRequired: 3000, estimatedValueInr: 1000, inStock: true },
  { id: 4, title: "Pressure Cooker", subtitle: "Heavy-base family pressure cooker", category: "Kitchen", iconEmoji: "🍲", pointsRequired: 4500, estimatedValueInr: 1500, inStock: true },
  { id: 5, title: "Luxury Dinner Set", subtitle: "Gold-accented fine ceramic dinnerware", category: "Tableware", iconEmoji: "🍽️", pointsRequired: 6000, estimatedValueInr: 2000, inStock: true },
];

const FALLBACK_DISTRIBUTOR_GIFTS: RewardGiftItem[] = [
  { id: 6, title: "Bicycle", subtitle: "Geared city & leisure bicycle", category: "Mobility", iconEmoji: "🚲", pointsRequired: 6000, estimatedValueInr: 6000, inStock: true },
  { id: 7, title: "Smart LED TV", subtitle: "Full HD / 4K Smart LED Television", category: "Electronics", iconEmoji: "📺", pointsRequired: 12000, estimatedValueInr: 12000, inStock: true },
  { id: 8, title: "Double Door Refrigerator", subtitle: "Frost-free inverter refrigerator", category: "Appliances", iconEmoji: "🧊", pointsRequired: 20000, estimatedValueInr: 20000, inStock: true },
  { id: 9, title: "Electric Scooter", subtitle: "Eco-friendly electric scooter", category: "Vehicles", iconEmoji: "🛵", pointsRequired: 40000, estimatedValueInr: 40000, inStock: true },
  { id: 10, title: "Hero Splendor", subtitle: "Brand new Hero Splendor motorcycle", category: "Vehicles", iconEmoji: "🏍️", pointsRequired: 100000, estimatedValueInr: 60000, inStock: true },
  { id: 11, title: "Hyundai Creta", subtitle: "Grand milestone award — Hyundai Creta SUV", category: "Grand Prizes", iconEmoji: "🚙", pointsRequired: 2500000, estimatedValueInr: 1500000, inStock: true },
];

export default function RewardsPage() {
  const [packRules, setPackRules] = useState<RewardPackRuleItem[]>(FALLBACK_PACK_RULES);
  const [customerGifts, setCustomerGifts] = useState<RewardGiftItem[]>(FALLBACK_CUSTOMER_GIFTS);
  const [distributorGifts, setDistributorGifts] = useState<RewardGiftItem[]>(FALLBACK_DISTRIBUTOR_GIFTS);

  useEffect(() => {
    fetchRewardsCatalog()
      .then((res) => {
        if (res.packRules?.length) setPackRules(res.packRules);
        if (res.customerGifts?.length) setCustomerGifts(res.customerGifts);
        if (res.distributorGifts?.length) setDistributorGifts(res.distributorGifts);
      })
      .catch(() => {
        // Fallback table remains visible
      });
  }, []);

  const distributorPortalUrl = `${API_BASE_URL}/distributor/login`;

  return (
    <div className="min-h-screen bg-ivory text-charcoal flex flex-col justify-between">
      <Header activePath="/rewards" />

      <main className="henley-container py-10 lg:py-16 space-y-12">
        {/* Hero */}
        <section className="rounded-3xl bg-gradient-to-br from-maroon via-[#5d1a2a] to-[#360d17] text-ivory p-8 sm:p-12 text-center space-y-4 border border-gold/30 shadow-md">
          <p className="text-xs font-sans uppercase tracking-[0.28em] text-gold font-semibold">
            ✦ Henley Family Rewards ✦
          </p>
          <h1 className="font-serif text-3xl sm:text-5xl text-ivory font-normal">
            Buy Henley · Earn Points · Redeem Premium Gifts
          </h1>
          <p className="text-xs sm:text-sm text-ivory/80 max-w-2xl mx-auto leading-relaxed">
            Every genuine Henley tea pack earns Reward Points—both automatically on online purchases and via pack QR Code Scan &amp; Earn. Retail customers and distributor partners unlock exclusive gifts delivered right to their doorstep.
          </p>
          <div className="pt-2 flex flex-wrap items-center justify-center gap-3">
            <a href="/account?tab=rewards">
              <Button variant="primary" className="!bg-gold !text-charcoal hover:!bg-gold/90">
                Open My Reward Wallet &amp; Scan QR →
              </Button>
            </a>
            <a href={distributorPortalUrl} target="_blank" rel="noopener noreferrer">
              <Button variant="secondary" className="!bg-white/10 !text-ivory !border-white/30 hover:!bg-white/20">
                Distributor Portal Login
              </Button>
            </a>
          </div>
        </section>

        {/* Dual Tier Showcase */}
        <section className="grid grid-cols-1 lg:grid-cols-2 gap-8">
          {/* Customer Rewards Card */}
          <div className="rounded-2xl border-2 border-maroon/25 bg-sand/30 overflow-hidden flex flex-col justify-between shadow-xs">
            <div>
              <div className="bg-maroon text-ivory px-6 py-5 text-center space-y-1">
                <p className="text-[11px] uppercase tracking-widest text-gold font-semibold">
                  Retail Customer Program
                </p>
                <h2 className="font-serif text-2xl sm:text-3xl font-normal">Customer Rewards</h2>
                <div className="inline-block mt-2 px-4 py-1 rounded-full bg-gold text-charcoal font-sans text-xs font-bold">
                  3 Points = ₹1 Reward Value
                </div>
                <p className="text-xs text-ivory/80 pt-1">
                  हर खरीद पर पॉइंट कमाएं और प्रीमियम गिफ्ट पाएं
                </p>
              </div>

              <div className="p-6 space-y-6">
                {/* Pack Table */}
                <div className="rounded-xl bg-white border border-border overflow-hidden">
                  <table className="w-full text-xs font-sans">
                    <thead>
                      <tr className="bg-maroon/10 text-maroon uppercase text-[10px] tracking-wider">
                        <th className="py-2.5 px-4 text-left">Tea Pack</th>
                        <th className="py-2.5 px-4 text-right">Customer Points</th>
                        <th className="py-2.5 px-4 text-right">Reward Value</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-border/70">
                      {packRules.map((rule) => (
                        <tr key={rule.packLabel}>
                          <td className="py-2.5 px-4 font-semibold text-charcoal">{rule.packLabel}</td>
                          <td className="py-2.5 px-4 text-right font-mono font-bold text-maroon">
                            {rule.customerPoints} pts
                          </td>
                          <td className="py-2.5 px-4 text-right text-charcoal/70">
                            ₹{rule.customerRupeeValue}
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>

                {/* Gifts */}
                <div className="space-y-2.5">
                  <h3 className="font-serif text-lg text-charcoal">Premium Customer Gifts</h3>
                  <div className="space-y-2">
                    {customerGifts.map((gift) => (
                      <div
                        key={gift.id}
                        className="flex items-center justify-between gap-3 p-3 rounded-xl bg-white border border-border/80"
                      >
                        <div className="flex items-center gap-3">
                          <span className="w-10 h-10 rounded-lg bg-sand/60 flex items-center justify-center text-xl">
                            {gift.iconEmoji || "🎁"}
                          </span>
                          <div>
                            <p className="text-xs sm:text-sm font-semibold text-charcoal">{gift.title}</p>
                            {gift.subtitle && (
                              <p className="text-[11px] text-charcoal/55">{gift.subtitle}</p>
                            )}
                          </div>
                        </div>
                        <div className="text-right shrink-0">
                          <p className="font-mono text-xs font-bold text-maroon">
                            {gift.pointsRequired.toLocaleString("en-IN")} Pts
                          </p>
                          <p className="text-[11px] text-charcoal/60">
                            (₹{gift.estimatedValueInr.toLocaleString("en-IN")})
                          </p>
                        </div>
                      </div>
                    ))}
                  </div>
                </div>
              </div>
            </div>

            <div className="px-6 pb-6">
              <a href="/account?tab=rewards" className="block">
                <Button variant="primary" className="w-full">
                  Scan Pack QR &amp; Redeem Customer Gifts →
                </Button>
              </a>
            </div>
          </div>

          {/* Distributor Rewards Card */}
          <div className="rounded-2xl border-2 border-[#0F3D2E]/30 bg-sand/30 overflow-hidden flex flex-col justify-between shadow-xs">
            <div>
              <div className="bg-[#0F3D2E] text-ivory px-6 py-5 text-center space-y-1">
                <p className="text-[11px] uppercase tracking-widest text-gold font-semibold">
                  Distributor / Direct Retailer Program
                </p>
                <h2 className="font-serif text-2xl sm:text-3xl font-normal">Distributor Rewards</h2>
                <div className="inline-block mt-2 px-4 py-1 rounded-full bg-gold text-charcoal font-sans text-xs font-bold">
                  1 Point = ₹0.06 Reward Value
                </div>
                <p className="text-xs text-ivory/80 pt-1">
                  खरीद और बिक्री – दोनों पर पॉइंट्स पाएं और बड़े गिफ्ट्स जीतें
                </p>
              </div>

              <div className="p-6 space-y-6">
                {/* Business Points Table */}
                <div className="rounded-xl bg-white border border-border overflow-hidden">
                  <table className="w-full text-xs font-sans">
                    <thead>
                      <tr className="bg-[#0F3D2E]/10 text-[#0F3D2E] uppercase text-[10px] tracking-wider">
                        <th className="py-2.5 px-3 text-left">Tea Pack</th>
                        <th className="py-2.5 px-3 text-right">Purchase</th>
                        <th className="py-2.5 px-3 text-right">Sale</th>
                        <th className="py-2.5 px-3 text-right">Total</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-border/70">
                      {packRules.map((rule) => (
                        <tr key={rule.packLabel}>
                          <td className="py-2.5 px-3 font-semibold text-charcoal">{rule.packLabel}</td>
                          <td className="py-2.5 px-3 text-right font-mono text-charcoal/80">
                            +{rule.distributorPurchasePoints ?? 0}
                          </td>
                          <td className="py-2.5 px-3 text-right font-mono text-charcoal/80">
                            +{rule.distributorSalePoints ?? 0}
                          </td>
                          <td className="py-2.5 px-3 text-right font-mono font-bold text-[#0F3D2E]">
                            {rule.distributorTotalPoints ?? 0} pts
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>

                {/* Milestone Gifts */}
                <div className="space-y-2.5">
                  <h3 className="font-serif text-lg text-charcoal">Big Distributor Milestone Rewards</h3>
                  <div className="space-y-2">
                    {distributorGifts.map((gift) => (
                      <div
                        key={gift.id}
                        className="flex items-center justify-between gap-3 p-3 rounded-xl bg-white border border-border/80"
                      >
                        <div className="flex items-center gap-3">
                          <span className="w-10 h-10 rounded-lg bg-[#0F3D2E]/10 flex items-center justify-center text-xl">
                            {gift.iconEmoji || "🏆"}
                          </span>
                          <div>
                            <p className="text-xs sm:text-sm font-semibold text-charcoal">{gift.title}</p>
                            {gift.subtitle && (
                              <p className="text-[11px] text-charcoal/55">{gift.subtitle}</p>
                            )}
                          </div>
                        </div>
                        <div className="text-right shrink-0">
                          <p className="font-mono text-xs font-bold text-[#0F3D2E]">
                            {gift.pointsRequired.toLocaleString("en-IN")} Pts
                          </p>
                          <p className="text-[11px] text-charcoal/60">
                            (₹{gift.estimatedValueInr.toLocaleString("en-IN")})
                          </p>
                        </div>
                      </div>
                    ))}
                  </div>
                  <p className="text-[11px] text-center font-medium text-[#0F3D2E] bg-[#0F3D2E]/10 rounded-lg py-2 px-3">
                    और भी बड़े रिवॉर्ड्स — Activa | Bullet | Swift | Scorpio
                  </p>
                </div>
              </div>
            </div>

            <div className="px-6 pb-6">
              <a href={distributorPortalUrl} target="_blank" rel="noopener noreferrer" className="block">
                <button
                  type="button"
                  className="w-full py-3 px-4 rounded-xl bg-[#0F3D2E] text-ivory text-xs font-sans font-semibold hover:bg-[#154A38] transition cursor-pointer"
                >
                  Open Distributor Rewards Portal →
                </button>
              </a>
            </div>
          </div>
        </section>

        {/* Bottom 5-Pillar Strip */}
        <section className="rounded-2xl bg-[#0F3D2E] text-ivory p-6 grid grid-cols-2 sm:grid-cols-5 gap-4 text-center text-xs font-sans">
          {[
            { icon: "📱", title: "QR Code Scan & Earn" },
            { icon: "🪙", title: "Reward Wallet" },
            { icon: "🎁", title: "Redeem Premium Gifts" },
            { icon: "🚚", title: "Gift Delivery" },
            { icon: "🎧", title: "Support & Tracking" },
          ].map((item) => (
            <div key={item.title} className="space-y-1.5">
              <div className="text-2xl">{item.icon}</div>
              <p className="font-semibold text-gold">{item.title}</p>
            </div>
          ))}
        </section>
      </main>

      <Footer />
    </div>
  );
}

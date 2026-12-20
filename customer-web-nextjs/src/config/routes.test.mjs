import { describe, expect, test } from "bun:test";
import { existsSync } from "node:fs";
import { NextRequest } from "next/server";
import nextConfig from "../../next.config";
import messages from "../../public/locales/tr.json";
import proxy from "../proxy";
import { customerLoginUrl, ROUTES } from "./routes";

describe("customer navigation", () => {
  test("every static menu destination has a page", () => {
    for (const route of Object.values(ROUTES)) {
      if (typeof route !== "string") continue;
      const path = route.split("?")[0];
      expect(existsSync(new URL(`../app/[locale]${path}/page.tsx`, import.meta.url))).toBe(true);
    }
  });

  test("saved addresses and the order menu open the same account tab", async () => {
    const redirects = await nextConfig.redirects();
    expect(ROUTES.ADDRESSES).toBe("/hesabim?tab=addresses");
    for (const prefix of ["", "/:locale"]) {
      expect(redirects).toContainEqual({
        source: `${prefix}/adreslerim`,
        destination: `${prefix || "/tr"}${ROUTES.ADDRESSES}`,
        permanent: true,
      });
    }
  });

  test("login returns to the address book and preserves existing order links", () => {
    const login = customerLoginUrl("tr", "/tr/hesabim", "?tab=addresses&redirect=other");
    expect(login).toBe("/tr/giris?redirect=%2Ftr%2Fhesabim%3Ftab%3Daddresses");
    expect(customerLoginUrl("tr", "/hesabim", "tab=addresses")).toBe(login);
    expect(customerLoginUrl("tr", "/tr/hesabim", "?tab=unknown")).toBe("/tr/giris");
    expect(customerLoginUrl("tr", "/tr/siparis/42", "?a=2", "#kargo"))
      .toBe("/tr/giris?redirect=%2Fsiparis%2F42%3Fa%3D2%23kargo");
  });

  test("old sitemap name and localized Apple icons resolve to existing assets", async () => {
    expect(await nextConfig.redirects()).toContainEqual({
      source: "/sitemap-index.xml", destination: "/sitemap_index.xml", permanent: true,
    });
    const icon = (await nextConfig.rewrites()).find(rule => rule.source.startsWith("/tr/apple/"));
    expect(icon.destination).toBe("/apple/:icon");
    expect(existsSync(new URL("../../public/apple/apple-touch-icon-180x180.png", import.meta.url))).toBe(true);
  });

  test("only matching, sellable old categories redirect, preserving filters", async () => {
    const originalFetch = globalThis.fetch;
    try {
      globalThis.fetch = async () => Response.json({ data: [
        { id: 1, category_slug: "kamp", parent_id: null, product_count: 0 },
        { id: 2, category_slug: "çadır", parent_id: 1, product_count: 2 },
        { id: 3, category_slug: "bos", parent_id: null, product_count: 0 },
      ] });
      for (const slug of ["kamp", "çadır", "bos", "silinmis"]) {
        const url = new URL(`https://shop.test/tr/category/${slug}?page=2`);
        const response = await proxy(new NextRequest(url));
        if (slug === "kamp" || slug === "çadır") {
          expect(response.status).toBe(308);
          expect(response.headers.get("location")).toBe(url.href.replace("/category/", "/kategori/"));
        } else {
          expect(response.headers.get("location")).toBeNull();
        }
      }
      globalThis.fetch = async () => new Response(null, { status: 503 });
      expect((await proxy(new NextRequest("https://shop.test/tr/category/kamp"))).status).toBe(503);
    } finally {
      globalThis.fetch = originalFetch;
    }
  });

  test("account message and notification pages have Turkish titles", () => {
    expect(messages.chat.messages).toBe("Mesajlarım");
    expect(messages.notification.title).toBe("Bildirimlerim");
  });
});

export const ROUTES = {
  HOME: "/",

  // Auth
  LOGIN: "/giris",
  REGISTER: "/kayit",
  FORGOT_PASSWORD: "/sifremi-unuttum",
  VERIFY_EMAIL: "/eposta-dogrula",
  SELLER_REGISTER: "/satici-basvuru",

  // Products
  PRODUCTS: "/urunler",
  PRODUCT_DETAIL: (slug: string) => `/urun/${slug}`,
  CATEGORIES: "/kategoriler",
  CATEGORY: (slug: string) => `/kategori/${slug}`,
  BRAND: (slug: string) => `/marka/${slug}`,
  SEARCH: "/ara",

  // Blog
  BLOG: "/blog",
  BLOG_DETAIL: (slug: string) => `/blog/${slug}`,

  // Stores
  STORES: "/magazalar",
  STORE_DETAIL: (slug: string) => `/magaza/${slug}`,

  // Static Pages
  ABOUT: "/hakkimizda",
  CONTACT: "/iletisim",
  CAMPAIGNS: "/kampanyalar",
  TERMS: "/kullanim-kosullari",
  PRIVACY: "/gizlilik-politikasi",
  COUPONS: "/kuponlar",

  // Customer (Protected)
  PROFILE: "/hesabim",
  ORDERS: "/siparislerim",
  ORDER_DETAIL: (id: string) => `/siparis/${id}`,
  WISHLIST: "/favorilerim",
  ADDRESSES: "/hesabim?tab=addresses",
  WALLET: "/cuzdan",
  SUPPORT: "/destek",

  // Cart & Checkout
  CART: "/sepet",
  CHECKOUT: "/odeme",
  ORDER_SUCCESS: "/siparis-basarili",
} as const;

export function customerLoginUrl(locale: string, pathname: string, search: string, hash = "") {
  const login = `/${locale}${ROUTES.LOGIN}`;
  const path = pathname.replace(/^\/[a-z]{2}(?=\/)/, "");
  if (path === ROUTES.PROFILE && new URLSearchParams(search).get("tab") === "addresses") {
    return `${login}?redirect=${encodeURIComponent(`/${locale}${ROUTES.ADDRESSES}`)}`;
  }
  if (isOrderCenterPath(path)) {
    return `${login}?redirect=${encodeURIComponent(path + search + hash)}`;
  }
  return login;
}

export function isOrderCenterPath(pathname: string) {
  return /^\/(?:[a-z]{2}\/)?(?:siparislerim|siparis\/[1-9][0-9]*)\/?$/.test(pathname);
}

export function isLegalDocumentPath(pathname: string) {
  return /^\/(?:[a-z]{2}\/)?(?:cerez-politikasi|mesafeli-satis-sozlesmesi|satici-sozlesmesi|on-bilgilendirme-formu)\/?$/.test(pathname);
}

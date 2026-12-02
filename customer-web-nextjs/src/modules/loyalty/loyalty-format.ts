const numberFormatter = new Intl.NumberFormat("tr-TR");
const voucherFormatter = new Intl.NumberFormat("tr-TR", {
  minimumFractionDigits: 2,
  maximumFractionDigits: 2,
});

export function formatLoyaltyPoints(points: number) {
  return numberFormatter.format(points);
}

export function formatLoyaltyValue(value: number) {
  return `${voucherFormatter.format(value)} TL`;
}

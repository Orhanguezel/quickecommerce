export const journalEndpoint = "/v1/admin/buyume";
export const journalKey = ["admin-growth-journal"];

export const owners = { ekip: "Ekip", codex: "Codex", yazilimci: "Yazılımcı" };
export const statuses = { acik: "Açık", yapildi: "Tamamlandı", iptal: "İptal" };
export const storyKinds = { yapildi: "Yapıldı", gozlem: "Gözlem", karar: "Karar", olcum: "Ölçüm", yazilimci_notu: "Yazılımcı notu" };
export const manualStoryKinds = Object.entries(storyKinds).filter(([key]) => key !== "yazilimci_notu");

type Author = { createdFirstName: string | null; createdLastName: string | null };
export type Task = Author & {
  id: number; title: string; detail: string; owner: keyof typeof owners;
  status: keyof typeof statuses; dueDate: string | null; doneDate: string | null; doneNote: string | null;
  closedFirstName: string | null; closedLastName: string | null;
};
export type Story = Author & {
  id: number; title: string; body: string; kind: keyof typeof storyKinds; entryDate: string;
  taskId: number | null; commentCount: number;
};
export type Comment = Author & { id: number; body: string; createdAt: string };
export type Permissions = { view: boolean; insert: boolean; update: boolean; delete: boolean; today: string };
export type List<T> = { items: T[]; total: number; lastPage: number };
export type Editor =
  | { type: "task"; task?: Task }
  | { type: "story"; story?: Story }
  | { type: "status"; task: Task; status: keyof typeof statuses }
  | { type: "delete"; kind: "gorevler" | "hikayeler"; record: Task | Story }
  | { type: "comments"; story: Story };

const date = new Intl.DateTimeFormat("tr-TR", { dateStyle: "medium", timeZone: "UTC" });

export function formatDate(value: string) {
  return date.format(new Date(value.slice(0, 10) + "T12:00:00Z"));
}

export function authorName(record: Author) {
  return [record.createdFirstName, record.createdLastName].filter(Boolean).join(" ");
}

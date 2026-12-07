import { Badge } from "@/components/ui/badge";

export type PermissionArea = {
  title: string;
  description: string;
  read: string;
  write: string;
  write_enabled: boolean;
};

type PermissionState = {
  available: boolean;
  active: boolean;
  approved: boolean;
  selected: boolean;
};

const badgeLayout = "mx-0 px-1.5 sm:px-2.5";

function PermissionCell({ area, mode, scopes, onToggle }: {
  area: PermissionArea;
  mode: "read" | "write";
  scopes: ReadonlyMap<string, PermissionState>;
  onToggle?: (code: string, checked: boolean) => void;
}) {
  const code = area[mode];
  const scope = scopes.get(code);
  if (mode === "write" && !area.write_enabled) {
    return <Badge variant="outline" className={badgeLayout}>Kapalı</Badge>;
  }
  if (!scope?.available) {
    return <Badge variant="outline" className={badgeLayout}>Yetki yok</Badge>;
  }

  const pending = scope.selected && !scope.approved;
  const label = scope.active ? "Etkin" : pending ? "Onay gerekli" : onToggle ? "Kapalı" : "İzinli";
  return (
    <div className="flex flex-wrap items-center gap-2">
      {onToggle && (
        <input
          type="checkbox"
          className="size-4 shrink-0 accent-primary"
          aria-label={area.title + (mode === "read" ? " okuma" : " yazma")}
          checked={scope.selected}
          onChange={event => onToggle(code, event.target.checked)}
        />
      )}
      <Badge variant={scope.active ? "default" : pending ? "secondary" : "outline"} className={badgeLayout}>{label}</Badge>
    </div>
  );
}

export function PermissionMatrix({ areas, scopes, onToggle }: {
  areas: PermissionArea[];
  scopes: ReadonlyMap<string, PermissionState>;
  onToggle?: (code: string, checked: boolean) => void;
}) {
  return (
    <div className="overflow-hidden rounded-md border bg-card">
      <table className="w-full table-fixed text-left text-sm">
        <caption className="sr-only">Asistan okuma ve yazma yetkileri</caption>
        <thead className="bg-muted/50 text-muted-foreground">
          <tr>
            <th scope="col" className="w-1/2 px-2 py-2 font-medium sm:px-4">İşlem alanı</th>
            <th scope="col" className="w-1/4 px-1.5 py-2 font-medium sm:px-4">Okuma</th>
            <th scope="col" className="w-1/4 px-1.5 py-2 font-medium sm:px-4">Yazma</th>
          </tr>
        </thead>
        <tbody>
          {areas.map(area => (
            <tr key={area.read} className="border-t">
              <th scope="row" className="break-words px-2 py-2.5 font-medium sm:px-4">
                {area.title}
                <span className="hidden text-xs font-normal text-muted-foreground sm:block">{area.description}</span>
              </th>
              <td className="px-1.5 py-2.5 sm:px-4"><PermissionCell area={area} mode="read" scopes={scopes} onToggle={onToggle} /></td>
              <td className="px-1.5 py-2.5 sm:px-4"><PermissionCell area={area} mode="write" scopes={scopes} onToggle={onToggle} /></td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

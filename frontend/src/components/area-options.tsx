export type AreaOption = { id: number; name: string; children: AreaOption[] };

/** Areas of one city for a select, with their sub-areas grouped below them. */
export function AreaOptions({ areas }: { areas: AreaOption[] }) {
  return areas.map((area) =>
    area.children.length ? (
      <optgroup key={area.id} label={area.name}>
        {[area, ...area.children].map(({ id, name }) => (
          <option key={id} value={id}>
            {name}
          </option>
        ))}
      </optgroup>
    ) : (
      <option key={area.id} value={area.id}>
        {area.name}
      </option>
    ),
  );
}

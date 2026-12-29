"use client";

import { useState } from "react";
import { useLocale } from "next-intl";
import { Button } from "@/components/ui/button";
import { CodeInput } from "@/components/ui/code-input";
import { Dialog } from "@/components/ui/dialog";
import {
  Badge,
  Card,
  DataTable,
  EmptyState,
  ErrorState,
  Skeleton,
  StatCard,
} from "@/components/ui/display";
import { Checkbox, SelectField, TextArea, TextField } from "@/components/ui/field";
import { FileUpload } from "@/components/ui/file-upload";
import { Tabs } from "@/components/ui/tabs";
import { formatMoney, formatNumber } from "@/lib/format";

const ROWS = [
  { id: "PL-0001", tutor: "Sample tutor A", fee: 150000, paid: true },
  { id: "PL-0002", tutor: "Sample tutor B", fee: 240000, paid: false },
];

export function Samples() {
  const locale = useLocale();
  const [code, setCode] = useState("");
  const [open, setOpen] = useState(false);

  return (
    <>
      <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <StatCard
          label="Collected"
          value={formatMoney(14892000, "BDT", locale)}
          note="Sample data"
        />
        <StatCard label="Tutors" value={formatNumber(1284, locale)} />
        <StatCard label="Academy" value={formatMoney(480000, "BDT", locale)} />
        <StatCard
          label="Refunded"
          value={formatMoney(-29900, "BDT", locale)}
        />
      </div>
      <Card className="flex flex-wrap gap-3">
        <Button>Primary</Button>
        <Button variant="accent">Accent</Button>
        <Button variant="outline" onClick={() => setOpen(true)}>
          Open dialog
        </Button>
        <Button variant="ghost">Ghost</Button>
        <Button variant="danger">Danger</Button>
        <Button loading>Loading</Button>
        <Button disabled>Disabled</Button>
      </Card>
      <Card className="flex flex-wrap gap-2">
        <Badge>Draft</Badge>
        <Badge tone="primary">Live</Badge>
        <Badge tone="success">Paid</Badge>
        <Badge tone="warning">Due</Badge>
        <Badge tone="danger">Overdue</Badge>
        <Badge tone="info">Held</Badge>
      </Card>
      <Card className="grid gap-4 sm:grid-cols-2">
        <TextField label="Mobile number" type="tel" placeholder="01XXXXXXXXX" />
        <TextField label="Email" type="email" error="Enter a valid email" />
        <SelectField label="Area" defaultValue="mirpur">
          <option value="mirpur">Mirpur</option>
          <option value="dhanmondi">Dhanmondi</option>
        </SelectField>
        <TextField label="Start date" type="date" hint="Any day from today" />
        <TextArea label="Notes" />
        <FileUpload label="NID front" hint="JPG, PNG or PDF" accept="image/*,.pdf" />
        <CodeInput label="Verification code" value={code} onChange={setCode} />
        <Checkbox label="I agree to the terms" />
      </Card>
      <Tabs
        label="Sample tabs"
        tabs={[
          {
            id: "table",
            label: "Table",
            content: (
              <DataTable
                caption="Sample placements"
                rows={ROWS}
                rowKey={(row) => row.id}
                columns={[
                  { key: "id", header: "Placement", cell: (row) => row.id },
                  { key: "tutor", header: "Tutor", cell: (row) => row.tutor },
                  {
                    key: "fee",
                    header: "Fee",
                    cell: (row) => formatMoney(row.fee, "BDT", locale),
                  },
                  {
                    key: "status",
                    header: "Status",
                    cell: (row) => (
                      <Badge tone={row.paid ? "success" : "warning"}>
                        {row.paid ? "Paid" : "Due"}
                      </Badge>
                    ),
                  },
                ]}
              />
            ),
          },
          {
            id: "states",
            label: "States",
            content: (
              <div className="grid gap-4">
                <EmptyState title="Nothing here yet" text="New items appear here." />
                <ErrorState title="Could not load" text="Check your connection." />
                <Skeleton className="h-16" />
              </div>
            ),
          },
        ]}
      />
      <Dialog open={open} title="Sample dialog" onClose={() => setOpen(false)}>
        <p className="text-muted">Press Escape or the button to close.</p>
      </Dialog>
    </>
  );
}

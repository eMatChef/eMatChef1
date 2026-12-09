// TEST_NOW=2028-01-15T10:00:00Z npm test — prüft, dass keine Spec vom heutigen Datum abhängt.
// Verschiebt nur Date (die Uhr läuft ab TEST_NOW weiter). Kein vi.useFakeTimers: das würde
// sich mit den Fake-Timern einzelner Specs vermischen.
const RealDate = Date
const offset = RealDate.parse(process.env.TEST_NOW as string) - RealDate.now()
if (Number.isNaN(offset)) throw new Error(`TEST_NOW ungültig: ${process.env.TEST_NOW}`)

class ShiftedDate extends RealDate {
  constructor(...args: unknown[]) {
    if (args.length === 0) super(RealDate.now() + offset)
    else super(...(args as [string | number | Date]))
  }
  static now(): number {
    return RealDate.now() + offset
  }
}

globalThis.Date = ShiftedDate as DateConstructor

# Changelog

This is the `v1` line (Silverstripe 4 and 5), bug fixes only. Silverstripe 5 and 6 are supported
by 2.x on `main`.

## 1.0.8 (2026-12-13)

- The field did not validate its own value, so any text could be saved as a coordinate. It now
  validates on submit: a value that is not a valid `"lat,long"` coordinate (the rules of 2.x's
  `validateLatLong()`: two numeric parts, latitude -90..90, longitude -180..180) fails the form's
  validation with a message on the field. An empty value still passes. `validateLatLong()` itself
  is unchanged on this line. (#5)

  **Consequence:** a record that already holds an invalid coordinate can no longer be saved
  through its edit form until the value is corrected or cleared. To switch the check off, set
  `validate_coordinate: false` on `Restruct\SilverStripe\Forms\LatLongField` (on by default;
  see the README, "Validation on save").

## 1.0.7 (2026-09-25)

- `calCulateDistance()` threw a `TypeError` on a malformed coordinate (for example a value from a
  visitor's cookie); it now returns `null`. Values that 1.0.6 parsed only partly (trailing text, a
  third part, a decimal comma, a float instead of a string) also return `null` now, where they used
  to give a distance with a PHP warning. Valid coordinates give the same distance as before.
- A field without address input fields threw a `TypeError` on PHP 8 as soon as it rendered.

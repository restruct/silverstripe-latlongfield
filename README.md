Simple Silverstripe Latlong Field
=================================

<img width="465" alt="Screenshot 2021-02-27 at 16 22 59" src="https://user-images.githubusercontent.com/1005986/109391592-26ad4e00-7918-11eb-89ee-c68f441f4549.png">
CMS editor can type street address, then click search. A (draggable) pointer will be shown on a map and the field's content will be replaced with the LatLong code. Originally abstracted from the mappable module (I think).

## Requirements
SilverStripe 5.0 or higher
**SS3-4 upgrade:** moved LatLongField::google_maps_api_key to environment var (see Config below)

## Config

```
.env:
GMAPS_API_KEY="..."
GMAPS_BROWSER_KEY="..." (optional secondary 'public' key to use in the browser)
```

### Validation on save

From 1.0.8 the field validates its value when the form is submitted: a value that is not a
`"lat,long"` coordinate (two numbers, latitude -90..90, longitude -180..180), such as an address
typed without clicking search, fails validation with a message on the field, and the record is not
saved. An empty value passes. Fields are validated through the form's validator, which every CMS
edit form has; a front-end form without a validator is not checked.

**This also applies to records that already hold an invalid value:** such a record can no longer
be saved through the form until the coordinate is corrected or cleared. Saving through the ORM
(`$record->write()`) is not affected. To switch the check off again (the behaviour before 1.0.8):

```yaml
Restruct\SilverStripe\Forms\LatLongField:
  validate_coordinate: false
```

### Provides global `$GMapsApiKey` template variable
```
<img src="//maps.googleapis.com/maps/api/staticmap?center=Leiden+NL&size=600x600&key=$GMapsApiKey" />
```

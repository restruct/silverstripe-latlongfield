<?php

namespace Restruct\SilverStripe\Forms;

use SilverStripe\Core\Environment;
use SilverStripe\Forms\Form;
use SilverStripe\Forms\FormField;
use SilverStripe\Forms\TextField;
use SilverStripe\ORM\ArrayList;
use SilverStripe\ORM\FieldType\DBHTMLVarchar;
use SilverStripe\View\ArrayData;
use SilverStripe\View\Requirements;
use SilverStripe\View\TemplateGlobalProvider;

class LatLongField
    extends TextField
    implements TemplateGlobalProvider
{
    protected $template = 'LatLongField';

    /**
     * Validate the value on submit (#5, on by default from 1.0.8): a value that is not a valid
     * coordinate fails the form's validation, so a record holding one cannot be saved until it is
     * corrected. An empty value always passes. Set to false to accept any text again (the
     * behaviour before 1.0.8).
     *
     * @config
     * @var bool
     */
    private static $validate_coordinate = true;

    /**
     * @var string[]
     */
    protected $address_input_fields = [];

    /**
     * @var string[]
     */
    protected $location_picker_options = [];

    public function __construct(string $name, ?string $title = null, string $value = '', ?int $maxLength = null, ?Form $form = null)
    {
        parent::__construct($name, $title, $value, $maxLength, $form);

        Requirements::css('restruct/silverstripe-latlongfield:client/css/latlongfield.css');
        Requirements::javascript('//maps.google.com/maps/api/js?key=' . self::gmaps_api_key());
        Requirements::javascript('restruct/silverstripe-latlongfield:client/js/jquery.locationpicker.js');
        Requirements::javascript('restruct/silverstripe-latlongfield:client/js/latlongfield.js');
    }

    public static function get_template_global_variables()
    {
        return [
            'GMapsApiKey' => 'gmaps_api_key',
        ];
    }

    /**
     * Get the value of GMAPS_API_KEY from environment.
     * Allowing an optional secondary GMAPS_BROWSER_KEY facilitates working with two keys,
     * one 'public' and one private (eg only for server-server use).
     *
     * @param bool $requirePrimaryKey require primary key (default is to return 'browser' key if available)
     * @return mixed
     */
    public static function gmaps_api_key($requirePrimaryKey = false)
    {
        if(!$requirePrimaryKey){
            $browserKey = Environment::getEnv('GMAPS_BROWSER_KEY');
            if($browserKey) {
                return $browserKey;
            }
        }
        return Environment::getEnv('GMAPS_API_KEY');
    }

    public function Field($properties = [])
    {
        $this->addExtraClass('text'); // for styling...

        if($this->address_input_fields) {
            $this->setAttribute('readonly', 'readonly');
        }
        if(!$this->getAttribute('placeholder')) {
            $this->setAttribute('placeholder', '(empty / no location yet)');
        }
        if(!$this->RightTitle() && !$this->getDescription()) {
            $this->setDescription('Type an address (eg. “49 Oxford Street, London”) and click “🔍” (search)');
        }
        return parent::Field($properties = []);
    }

    /**
     * @return array of address field names
     */
    public function getAddressInputFields()
    {
        # Initialised: without it, a field with no address fields counted an undefined variable,
        # which is a TypeError on PHP 8 as soon as the template runs
        $fields = [];
        foreach ($this->address_input_fields as $field) {
            $fields[] = is_object($field) && is_a($field, FormField::class) ? $field->getName() : $field;
        }
        return count($fields) ? $fields : null;
    }


    /**
     * @param string $fieldName
     */
    public function addAddressInputField($fieldName)
    {
        $this->address_input_fields[] = $fieldName;
    }

    /**
     * @param array $fieldNames
     */
    public function setAddressInputFields(array $fieldNames)
    {
        $this->address_input_fields = $fieldNames;
    }

    /**
     * @return boolean|ArrayList
     */
    public function getLocationPickerOptions()
    {
        return count($this->location_picker_options) ? $this->location_picker_options : null;
    }

    /**
     * @param array $options
     */
    public function setLocationPickerOptions(array $options)
    {
        foreach($options as $key => $val){
            $this->location_picker_options[$key] = $val;
        }
    }

    /**
     * Validate the coordinate on submit (#5); see the `validate_coordinate` config.
     *
     * Uses the rules of 2.x's validateLatLong() (two numeric parts, latitude -90..90, longitude
     * -180..180), not this line's validateLatLong(), whose floatval() test rejects any coordinate
     * on the equator or the prime meridian and accepts "52abc,4". validateLatLong() itself stays as
     * it is on this bug-fix line.
     *
     * @param \SilverStripe\Forms\Validator $validator
     * @return bool
     */
    public function validate($validator)
    {
        $result = parent::validate($validator);

        $value = $this->dataValue();
        if (!static::config()->get('validate_coordinate') || $value === null || $value === '') {
            return $result;
        }
        $parts = self::splitLatLong($value);
        if ($parts !== null && abs($parts[0]) <= 90 && abs($parts[1]) <= 180) {
            return $result;
        }

        $name = strip_tags($this->Title() ? $this->Title() : $this->getName());
        $validator->validationError(
            $this->getName(),
            _t(
                self::class . '.INVALID_COORDINATE',
                '"{name}" is not a valid coordinate. Enter latitude,longitude in decimal degrees, for example 52.16502,4.48318.',
                ['name' => $name]
            ),
            'validation'
        );
        return false;
    }

    /*
     * Helpers
     */

    // validate a string to be a valid lat long value 52.12759,5.429787
    public static function validateLatLong($val)
    {
        $LatLngArr = explode(',', $val);
        if(count($LatLngArr) == 2){
            if(floatval($LatLngArr[0]) && floatval($LatLngArr[1])){
                return true;
            }else{
                return false;
            }
        }
        return false;
    }

    public static function GeoCode($address)
    {
        $gmaps_api_key = self::gmaps_api_key(true);
        if(!$gmaps_api_key) {
            return user_error('No GMAPS_API_KEY set in ENV, LatLongField::GeoCode()');
        }

        //https://maps.googleapis.com/maps/api/geocode/json?address=1600+Amphitheatre+Parkway,+Mountain+View,+CA&key=YOUR_API_KEY
        $url = "https://maps.googleapis.com/maps/api/geocode/json?key={$gmaps_api_key}";
        $url .= "&address=" . urlencode($address);

        $result = file_get_contents($url);
        $data = json_decode($result, TRUE);

        // return first result
        if($data['status']=="OK"){
            return array_shift($data['results']);
        }
        return null;
    }


    /*
     * Calculate the distance between two geo coordinates in KM
     * Returns null when either coordinate is not a "lat,long" string with two numeric parts: this
     * used to throw a TypeError on PHP 8, and projects pass in values from visitors' cookies.
     */
    public static function calCulateDistance($fromcoordinate, $tocoordinate, $decimals=0)
    {
//        // Create procedure if not exists;
//        $exists = DB::query("SELECT IF(
//			EXISTS (
//				SELECT 1 FROM Information_schema.Routines
//				WHERE SPECIFIC_NAME = 'calc_distance'
//				AND ROUTINE_TYPE='FUNCTION'
//				),
//			'function exists', 'not found')");
////		Debug::dump($exists->numRecords( ));
//        if (array_shift($exists->first()) == 'not found') {
//            Debug::dump('LatLongField::calCulateDistance - INFO: DEFINING calc_distance FUNCTION in DB');
//            DB::query("CREATE FUNCTION calc_distance
//					(lat1 DECIMAL(10,6), long1 DECIMAL(10,6), lat2 DECIMAL(10,6), long2 DECIMAL(10,6))
//					RETURNS DECIMAL(10,6)
//					RETURN (6353 * 2 * ASIN(SQRT(
//							POWER(SIN((lat1 - abs(lat2)) * pi()/180 / 2),2) + COS(lat1 * pi()/180 )
//							* COS( abs(lat2) *  pi()/180) * POWER(SIN((long1 - long2) *  pi()/180 / 2), $decimals)
//						)))");
//        }
//        $query_result = DB::query("SELECT ROUND(calc_distance($fromcoordinate,$tocoordinate), 0)");
//        $result = array_shift($query_result->first());
////		Debug::dump("Distance between Eiffel Tower (48.858278,2.294254) and Big Ben (51.500705,-0.124575)
////			".DB::query("SELECT ROUND(calc_distance(51.500705,-0.124575,48.858278,2.294254), 2)")." KM");
//        //Debug::dump("Distance Eiffel Tower (48.858278,2.294254) - Big Ben (51.500705,-0.124575): $result KM");
//        return $result;

//        [$lat1, $lng1] = explode(",", $fromcoordinate, 2);
//        [$lat2, $lng2] = explode(",", $tocoordinate, 2);
        $from = self::splitLatLong($fromcoordinate);
        $to = self::splitLatLong($tocoordinate);
        if ($from === null || $to === null) {
            return null;
        }
        list($lat1, $lng1) = $from;
        list($lat2, $lng2) = $to;

        $pi80 = M_PI / 180;
        $lat1 *= $pi80;
        $lng1 *= $pi80;
        $lat2 *= $pi80;
        $lng2 *= $pi80;

        $r = 6372.797; // mean radius of Earth in km
        $dlat = $lat2 - $lat1;
        $dlng = $lng2 - $lng1;
        $a = sin($dlat / 2) * sin($dlat / 2) + cos($lat1) * cos($lat2) * sin($dlng / 2) * sin($dlng / 2);
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
        $km = $r * $c;

        //return $km;
        return round($km, $decimals);
    }

    /**
     * Split a "lat,long" string into two floats, or null when it is not a string of exactly two
     * numeric parts (surrounding whitespace allowed). Deliberately no range check on this 1.x line,
     * so validateLatLong() and the distances computed for existing values do not change.
     *
     * @param mixed $val
     * @return float[]|null [lat, long]
     */
    protected static function splitLatLong($val)
    {
        if (!is_string($val)) {
            return null;
        }
        $parts = explode(',', $val);
        if (count($parts) !== 2) {
            return null;
        }
        $parts = array_map('trim', $parts);
        if (!is_numeric($parts[0]) || !is_numeric($parts[1])) {
            return null;
        }
        return [(float) $parts[0], (float) $parts[1]];
    }

}

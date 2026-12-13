<?php

namespace Restruct\SilverStripe\Forms;

use SilverStripe\Core\Extension;

/**
 * Validates a LatLongField's value on submit with LatLongField::validateLatLong() (#5), so a value
 * that is not a "lat,long" coordinate can no longer be saved. An empty value passes: whether the
 * field may be left empty is the form validator's business (RequiredFields).
 *
 * An extension rather than a validate() override, because the field-level API differs between
 * the two supported framework majors and one class cannot declare both signatures:
 * - framework 5: validate($validator): bool, which TextField ends with the
 *   `updateValidationResult` hook (through extendValidationResult());
 * - framework 6: validate(): ValidationResult, which FormField ends with the `updateValidate` hook.
 * Each major calls only its own hook, so exactly one of the two methods below runs.
 *
 * Switched off with the `validate_coordinate` config of LatLongField (on by default).
 *
 * @extends Extension<LatLongField>
 */
class LatLongFieldValidation extends Extension
{
    /**
     * Framework 5 hook, called at the end of TextField::validate($validator).
     *
     * @param bool $result
     * @param \SilverStripe\Forms\Validator $validator
     */
    public function updateValidationResult(&$result, $validator)
    {
        $message = $this->invalidCoordinateMessage();
        if ($message !== null) {
            $validator->validationError($this->owner->getName(), $message, 'validation');
            $result = false;
        }
    }

    /**
     * Framework 6 hook, called at the end of FormField::validate().
     *
     * @param \SilverStripe\Core\Validation\ValidationResult $result
     */
    public function updateValidate($result)
    {
        $message = $this->invalidCoordinateMessage();
        if ($message !== null) {
            $result->addFieldError($this->owner->getName(), $message, 'validation');
        }
    }

    /**
     * The validation message when the field holds a value that is not a valid coordinate, or null
     * when the value is fine (or empty, or validation is switched off).
     *
     * @return string|null
     */
    protected function invalidCoordinateMessage()
    {
        /** @var LatLongField $field */
        $field = $this->owner;
        if (!$field->config()->get('validate_coordinate')) {
            return null;
        }
        $value = $field->dataValue();
        if ($value === null || $value === '') {
            return null;
        }
        if (LatLongField::validateLatLong($value)) {
            return null;
        }
        $name = strip_tags($field->Title() ? $field->Title() : $field->getName());
        return _t(
            LatLongField::class . '.INVALID_COORDINATE',
            '"{name}" is not a valid coordinate. Enter latitude,longitude in decimal degrees, for example 52.16502,4.48318.',
            ['name' => $name]
        );
    }
}

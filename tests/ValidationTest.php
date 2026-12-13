<?php

namespace Restruct\LatLong\Tests;

use Restruct\SilverStripe\Forms\LatLongField;
use SilverStripe\Control\Controller;
use SilverStripe\Core\Config\Config;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\Form;

/**
 * The field validates its own value on submit (#5): a value that validateLatLong() rejects can no
 * longer be saved, an empty value still can (whether the field is required is up to the form's
 * validator), and the config switch `validate_coordinate` turns the check off.
 *
 * Checked through Form::validate(), the way a submitted form is checked, so the same test covers
 * both framework majors although the field-level API differs between them (framework 5:
 * `validate($validator)` returning bool; framework 6: `validate()` returning a ValidationResult).
 * On framework 5 the form carries an (empty) RequiredFields validator, because framework 5 only
 * validates fields through a form validator (every CMS edit form has one); framework 6 validates
 * every field itself, and moved RequiredFields to Forms\Validation\RequiredFieldsValidator.
 */
class ValidationTest extends SapphireTest
{
    /**
     * Validate a form holding only a LatLongField with this value.
     *
     * @param mixed $value
     * @return array [bool valid, array messages of the GPS field]
     */
    private function validateValue($value): array
    {
        $field = LatLongField::create('GPS', 'Position');
        $validator = class_exists('SilverStripe\\Forms\\RequiredFields')
            ? Injector::inst()->create('SilverStripe\\Forms\\RequiredFields')
            : null;
        $form = Form::create(Controller::create(), 'Form', FieldList::create($field), FieldList::create(), $validator);
        $field->setValue($value);

        $result = $form->validate();
        $messages = [];
        foreach ($result->getMessages() as $message) {
            # Framework 5 keys messages by an index, framework 6 by a hash; the field name is in
            # 'fieldName' on both
            if (($message['fieldName'] ?? null) === 'GPS') {
                $messages[] = $message['message'];
            }
        }
        return [$result->isValid(), $messages];
    }

    public function testAnInvalidCoordinateFailsValidation()
    {
        # not a pair, trailing text, three parts, decimal comma, out of range, text
        foreach (['52.1', '52abc,4', '52.1,4.4,1', '52,1;4,4', '91,4', '52,181', 'abc,def', 'Breestraat 1, Leiden'] as $bad) {
            [$valid, $messages] = $this->validateValue($bad);
            $this->assertFalse($valid, var_export($bad, true) . ' must not validate');
            $this->assertCount(1, $messages, var_export($bad, true) . ' must give one message on the field');
            $this->assertStringContainsString('Position', $messages[0], 'the message names the field by its title');
        }
    }

    public function testAValidCoordinateValidates()
    {
        # including the equator / prime meridian and whitespace after the comma
        foreach (['52.16502,4.48318', '-33.92487, 18.42406', '0,0', '90,-180'] as $good) {
            [$valid, $messages] = $this->validateValue($good);
            $this->assertTrue($valid, var_export($good, true) . ' must validate');
            $this->assertSame([], $messages);
        }
    }

    public function testAnEmptyValueValidates()
    {
        # "no location yet" is a valid state; making the field required is the form validator's job
        foreach (['', null] as $empty) {
            [$valid, $messages] = $this->validateValue($empty);
            $this->assertTrue($valid, var_export($empty, true) . ' must validate');
            $this->assertSame([], $messages);
        }
    }

    public function testValidationCanBeSwitchedOffInConfig()
    {
        Config::modify()->set(LatLongField::class, 'validate_coordinate', false);

        [$valid, $messages] = $this->validateValue('Breestraat 1, Leiden');
        $this->assertTrue($valid);
        $this->assertSame([], $messages);
    }

    public function testValidationIsOnByDefault()
    {
        $this->assertTrue(LatLongField::config()->get('validate_coordinate'));
    }
}

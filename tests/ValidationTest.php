<?php

namespace Restruct\LatLong\Tests;

use Restruct\SilverStripe\Forms\LatLongField;
use SilverStripe\Control\Controller;
use SilverStripe\Core\Config\Config;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\Form;
use SilverStripe\Forms\RequiredFields;

/**
 * The field validates its own value on submit (#5, 1.0.8): a value that is not a valid "lat,long"
 * coordinate can no longer be saved, an empty value still can, and the config switch
 * `validate_coordinate` turns the check off. The rules are those of 2.x's validateLatLong(): two
 * numeric parts, latitude -90..90, longitude -180..180. validateLatLong() itself is unchanged on
 * this line.
 *
 * Checked through the form's validator, the way a submitted form is checked (Silverstripe 4 and 5
 * only validate fields through one; every CMS edit form has one).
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
        $form = Form::create(Controller::create(), 'Form', FieldList::create($field), FieldList::create(), RequiredFields::create());
        $field->setValue($value);

        $result = $form->getValidator()->validate();
        $messages = [];
        foreach ($result->getMessages() as $message) {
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
        # including the equator / prime meridian (validateLatLong() on this line rejects those, so
        # it is not what the field validates with) and whitespace after the comma
        foreach (['52.16502,4.48318', '-33.92487, 18.42406', '0,0', '0,5.1', '90,-180'] as $good) {
            [$valid, $messages] = $this->validateValue($good);
            $this->assertTrue($valid, var_export($good, true) . ' must validate');
            $this->assertSame([], $messages);
        }
    }

    public function testAnEmptyValueValidates()
    {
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

    public function testValidateLatLongIsUnchanged()
    {
        # The 1.x helper keeps its own (floatval) behaviour; see the changelog of 1.0.8
        $this->assertTrue(LatLongField::validateLatLong('52.16502,4.48318'));
        $this->assertFalse(LatLongField::validateLatLong('0,5.1'));
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Localization;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

final class NepaliValidationTest extends TestCase
{
    public function test_nepali_validation_covers_rules_declared_in_form_requests(): void
    {
        $rules = [];
        foreach (File::allFiles(app_path('Http/Requests')) as $file) {
            preg_match_all("/'([a-z_]+)(?::[^']*)?'/", $file->getContents(), $matches);
            foreach ($matches[1] as $rule) {
                if (in_array($rule, ['required', 'required_if', 'required_with', 'string', 'max', 'min', 'numeric', 'integer', 'date', 'date_format', 'after_or_equal', 'before_or_equal', 'in', 'exists', 'unique', 'array', 'email', 'confirmed', 'boolean', 'image', 'mimes', 'file', 'size', 'regex', 'digits', 'digits_between', 'between', 'required_without', 'required_unless', 'accepted', 'url', 'same', 'different', 'present', 'alpha_num', 'date_equals'], true)) {
                    $rules[$rule] = true;
                }
            }
        }

        $english = require base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php');
        $nepali = require lang_path('ne/validation.php');
        foreach (array_keys($rules) as $rule) {
            self::assertArrayHasKey($rule, $english);
            self::assertArrayHasKey($rule, $nepali, "Missing Nepali validation line for {$rule}");
        }
    }

    public function test_nepali_password_messages_cover_password_broker_statuses(): void
    {
        $english = require base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/passwords.php');
        $nepali = require lang_path('ne/passwords.php');
        self::assertSame(array_keys($english), array_keys($nepali));
    }

    public function test_nepali_locale_does_not_use_the_old_supplier_term(): void
    {
        foreach (File::allFiles(lang_path('ne')) as $file) {
            self::assertStringNotContainsString('आपूर्तिकर्ता', $file->getContents(), $file->getRelativePathname());
        }
    }
}

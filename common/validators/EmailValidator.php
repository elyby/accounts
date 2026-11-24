<?php
declare(strict_types=1);

namespace common\validators;

use common\helpers\Error as E;
use common\helpers\StringHelper;
use common\models\Account;
use Ely\Yii2\TempmailValidator;
use yii\base\Model;
use yii\db\QueryInterface;
use yii\validators;
use yii\validators\Validator;

final class EmailValidator extends Validator {

    /**
     * @phpstan-var \Closure(): int the function must return the account id for which the current validation is being performed.
     * Allows you to skip the email uniqueness check for the current account.
     */
    public ?\Closure $accountCallback = null;

    public $skipOnEmpty = false;

    public function validateAttribute($model, $attribute): void {
        $trim = new validators\FilterValidator(['filter' => StringHelper::trim(...)]);

        $required = new validators\RequiredValidator();
        $required->message = E::EMAIL_REQUIRED;

        $length = new validators\StringValidator();
        $length->max = 255;
        $length->tooLong = E::EMAIL_TOO_LONG;

        $email = new validators\EmailValidator();
        $email->checkDNS = true;
        $email->enableIDN = true;
        $email->message = E::EMAIL_INVALID;

        $additionalEmail = new class extends Validator {
            protected function validateValue($value): ?array {
                // Disallow emails starting with slash since Postfix (or someone before?) can't correctly handle it
                if (str_starts_with((string)$value, '/')) {
                    return [E::EMAIL_INVALID, []];
                }

                return null;
            }
        };

        $tempmail = new TempmailValidator();
        $tempmail->message = E::EMAIL_IS_TEMPMAIL;

        $blacklist = new class extends Validator {
            public $hosts = [
                '/^seznam\.cz$/',
                // Microsoft rejects our emails
                '/^outlook\..+$/',
                '/^hotmail\..+$/',
                '/^live\..+$/',
                '/^windowslive\..+$/',
                '/^msn\..+$/',
                '/^email\.msn\.com$/',
                '/^livemail\.tw$/',
                '/^passport\.com$/',
            ];

            protected function validateValue($value): ?array {
                $host = mb_strtolower(explode('@', (string)$value)[1]);
                foreach ($this->hosts as $pattern) {
                    if (preg_match($pattern, $host) === 1) {
                        return [E::EMAIL_HOST_IS_NOT_ALLOWED, []];
                    }
                }

                return null;
            }
        };

        $idnaDomain = new validators\FilterValidator(['filter' => function(string $value) use ($model, $attribute): string {
            [$name, $domain] = explode('@', $value);
            $idnName = idn_to_ascii($name);
            $idnDomain = idn_to_ascii($domain);
            if ($idnName === false || $idnDomain === false) {
                $this->addError($model, $attribute, E::EMAIL_INVALID);
                return '';
            }

            return "{$idnName}@{$idnDomain}";
        }]);

        $unique = new validators\UniqueValidator();
        $unique->message = E::EMAIL_NOT_AVAILABLE;
        $unique->targetClass = Account::class;
        $unique->targetAttribute = 'email';
        if ($this->accountCallback !== null) {
            $unique->filter = function(QueryInterface $query): void {
                $query->andWhere(['NOT', ['id' => ($this->accountCallback)()]]);
            };
        }

        $this->executeValidation($trim, $model, $attribute)
        && $this->executeValidation($required, $model, $attribute)
        && $this->executeValidation($length, $model, $attribute)
        && $this->executeValidation($email, $model, $attribute)
        && $this->executeValidation($additionalEmail, $model, $attribute)
        && $this->executeValidation($tempmail, $model, $attribute)
        && $this->executeValidation($blacklist, $model, $attribute)
        && $this->executeValidation($idnaDomain, $model, $attribute)
        && $this->executeValidation($unique, $model, $attribute);
    }

    private function executeValidation(Validator $validator, Model $model, string $attribute): bool {
        $validator->validateAttribute($model, $attribute);
        return !$model->hasErrors($attribute);
    }

}

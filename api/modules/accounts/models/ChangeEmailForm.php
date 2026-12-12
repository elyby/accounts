<?php
namespace api\modules\accounts\models;

use api\rbac\Permissions as P;
use api\validators\EmailActivationKeyValidator;
use common\models\EmailActivation;
use common\validators\EmailValidator;
use Webmozart\Assert\Assert;
use Yii;

class ChangeEmailForm extends AccountActionForm {

    public $key;

    /**
     * Allows bypass email verification. Used only by the a client trusted to skip the identity verification.
     */
    public mixed $email = null;

    public function rules(): array {
        return [
            ['key', EmailActivationKeyValidator::class, 'type' => EmailActivation::TYPE_NEW_EMAIL_CONFIRMATION, 'when' => fn() => !$this->isDirectChange()],
            ['email', EmailValidator::class, 'accountCallback' => fn() => $this->getAccount()->id, 'when' => fn() => $this->isDirectChange()],
        ];
    }

    public function performAction(): bool {
        if (!$this->validate()) {
            return false;
        }

        $transaction = Yii::$app->db->beginTransaction();

        $account = $this->getAccount();
        if ($this->isDirectChange()) {
            // An unfinished change started by the owner must not overwrite the email set now
            EmailActivation::deleteAll([
                'account_id' => $account->id,
                'type' => [
                    EmailActivation::TYPE_CURRENT_EMAIL_CONFIRMATION,
                    EmailActivation::TYPE_NEW_EMAIL_CONFIRMATION,
                ],
            ]);
            $account->email = $this->email;
        } else {
            /** @var \common\models\confirmations\NewEmailConfirmation $activation */
            $activation = $this->key;
            $activation->delete();
            $account->email = $activation->newEmail;
        }

        Assert::true($account->save(), 'Cannot save new account email value');

        $transaction->commit();

        return true;
    }

    private function isDirectChange(): bool {
        return $this->email !== null
            && Yii::$app->user->can(P::ESCAPE_IDENTITY_VERIFICATION);
    }

}

<?php
namespace api\tests\functional\accounts;

use api\tests\_pages\AccountsRoute;
use api\tests\functional\_steps\OauthSteps;
use api\tests\FunctionalTester;
use common\models\EmailActivation;

class ChangeEmailConfirmNewEmailCest {

    private AccountsRoute $route;

    public function _before(FunctionalTester $I): void {
        $this->route = new AccountsRoute($I);
    }

    public function testConfirmNewEmail(FunctionalTester $I): void {
        $I->wantTo('change my email and get changed value');
        $I->amAuthenticated('CrafterGameplays');

        $this->route->changeEmail(8, key: 'H28HBDCHHAG2HGHGHS');
        $I->canSeeResponseCodeIs(200);
        $I->canSeeResponseIsJson();
        $I->canSeeResponseContainsJson([
            'success' => true,
            'data' => [
                'email' => 'my-new-email@ely.by',
            ],
        ]);
    }

    public function testCannotSkipTheEmailConfirmation(FunctionalTester $I): void {
        $I->amAuthenticated('CrafterGameplays');

        $this->route->changeEmail(8, email: 'set-by-owner@ely.by');
        $I->canSeeResponseContainsJson([
            'success' => false,
            'errors' => [
                'key' => 'error.key_required',
            ],
        ]);
    }

    public function testChangeEmailInternal(OauthSteps $I): void {
        $accessToken = $I->getAccessTokenByClientCredentialsGrant(['change_account_email', 'escape_identity_verification']);
        $I->amBearerAuthenticated($accessToken);

        $this->route->changeEmail(8, email: 'set-by-admin@ely.by');
        $I->canSeeResponseCodeIs(200);
        $I->canSeeResponseContainsJson([
            'success' => true,
            'data' => [
                'email' => 'set-by-admin@ely.by',
            ],
        ]);
        $I->cantSeeRecord(EmailActivation::class, ['key' => 'H28HBDCHHAG2HGHGHS']);
    }

}

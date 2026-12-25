<?php

require_once APPPATH . '/libraries/storage.php';
require_once APPPATH . '/controllers/api/base.php';

use service\AccessControl\UserAccessController;
use service\Network\Request;
use service\Network\Response;
use service\Utility\Helper;
use service\Utility\UUID;
use service\Utility\EmailCode;
use service\MessageService\Email\EmailSender;

use service\Utility\GoogleAuthenticator;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Color\Color;
use Endroid\QrCode\Writer\SvgWriter;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel\ErrorCorrectionLevelLow;
use Endroid\QrCode\RoundBlockSizeMode\RoundBlockSizeModeMargin;
use service\MessageService\Email\EmailTemplate;

class User extends Base
{
    protected $emailCodes;

    public function __construct()
    {
        parent::__construct();
        $this->emailCodes = new EmailCode($this->db);
        $this->load->model('User_model', 'userModel');
        $this->load->model('User_sshkey_model', 'userSshkeyModel');
        $this->load->model('Notification_model', 'notificationModel');
    }

    public function info_get()
    {
        $userInfo = Request::parse()->authData['userData'];
        $userInfo = $this->userModel->normalize([$userInfo], TRUE);

        Response::output($userInfo[0]);
    }

    public function listKey_get()
    {
        $userInfo = Request::parse()->authData['userData'];
        $keys = $this->userSshkeyModel->list($userInfo['u_key']);
        $normalizedKeyList = $this->userSshkeyModel->normalize($keys);

        Response::output($normalizedKeyList);
    }

    public function addSSHKey_post()
    {
        $userInfo = Request::parse()->authData['userData'];
        $data = Request::parse()->parsed;

        if (!is_string($data['name'] ?? NULL) || !Helper::isSSHKeyLabel($data['name'])
            || !is_string($data['key'] ?? NULL) || !Helper::isSSHKeyData($data['key'])) {
            Response::reject(0x0201);
        }

        $keyType = Helper::getSSHKeyType($data['key']);
        $keyHash = Helper::getSSHKeyHash($data['key']);

        // check duplicate
        if ($this->userSshkeyModel->searchKeyHash($keyHash)) {
            Response::reject(0x040D);
        }

        // insert
        $result = $this->userSshkeyModel->add($userInfo['u_key'], $data['name'], $keyType, $keyHash, $data['key']);
        if (!$result) {
            Response::reject(0x0405);
        }

        Response::output([]);
    }

    public function removeSSHKey_post()
    {
        $userInfo = Request::parse()->authData['userData'];
        $data = Request::parse()->parsed;

        if (!$data['id']) {
            Response::reject(0x0201);
        }

        $sshKeyData = $this->userSshkeyModel->get($data['id']);
        if (!$sshKeyData || $sshKeyData['u_key'] !== $userInfo['u_key']) {
            Response::reject(0x0106);
        }

        // delete
        $result = $this->userSshkeyModel->delete($data['id']);
        if (!$result) {
            Response::reject(0x0405);
        }

        Response::output([]);
    }

    public function getCountriesCode_post()
    {
        $data = array();
        $this->config->load('countries_item', TRUE);
        $countries = $this->config->item('countries', 'countries_item');
        $data['countries'] = $countries;

        return Response::output($data);
    }

    public function updateBasicInfo_post () {
        $userInfo = Request::parse()->authData['userData'];
        $data = Request::parse()->parsed;
        $uKey = $userInfo['u_key'];

        $name = $data['name'];
        $email = $data['email'];
        $team = $data['team'];
        $role = $data['role'];

        if (!$name || !$email) {
            Response::reject(0x0201);
        }

        $updateData = [];
        $updateData['u_name'] = $name;
        $updateData['u_email'] = $email;
        $updateData['u_team'] = $team;
        $updateData['u_role'] = $role;
        $updateData['u_updated'] = date("Y-m-d H:i:s");
        $this->db->where('u_key', $uKey);
        $this->db->update('users', $updateData);
        Response::output([]);
    }

    public function update_post()
    {
        $userInfo = Request::parse()->authData['userData'];
        $data = Request::parse()->parsed;
        $uKey = $userInfo['u_key'];
        $field = $data['field'];
        $value = $data['data'];

        if (!$field || !$value) {
            Response::reject(0x0201);
        }

        $data = array();

        switch ($field) {
            case "name":
                if (!$value || mb_strlen($value) > 15) {
                    Response::reject(0x0201);
                }
                $data['u_name'] = $value;
                break;
            case "job":
                $data['u_job'] = $value;
                break;
            case "company":
                $data['u_company'] = $value;
                break;
            case "tel":
                $data['u_tel'] = $value;
                break;
            case "location":
                $data['u_location'] = $value;
                break;
        }

        // 是否发生改变
        if ($userInfo['u_' . $field] == $data['u_' . $field]) {
            Response::reject(0x0405);
        }

        if ($data) {
            $data['u_updated'] = date("Y-m-d H:i:s");
            $this->db->where('u_key', $uKey);
            $this->db->update('users', $data);
        }

        Response::output([]);
    }

    public function uploadAvatar_post()
    {
        $userInfo = Request::parse()->authData['userData'];
        $data = Request::parse()->parsed;
        $tmpName = $_FILES['avatar']['tmp_name'];
        $uKey = $userInfo['u_key'];

        if (!$tmpName) {
            Response::reject(0x0201);
        }

        $key = UUID::getKey();
        $storage = Storage::factory('avatar');
        $path = $storage->getPathByFileName($key);
        $storage->moveUploadFile($tmpName, $path);

        $data = array('u_avatar' => $key);
        $this->db->where('u_key', $uKey);
        $this->db->update('users', $data);

        Response::output([]);
    }

    public function updatePassword_post() {
        $userInfo = Request::parse()->authData['userData'];
        $data = Request::parse()->parsed;
        $uKey = $userInfo['u_key'];

        $oldPassword = $data['current'];
        $newPassword = $data['new'];

        if ($oldPassword && $newPassword) {
            if ($this->userModel->checkPassword($uKey, $oldPassword)) {
                $this->userModel->setPassword($uKey, $newPassword);
                Response::output([]);
            }
            Response::reject(0x0410);
        }
        Response::reject(0x0201);
    }

    public function getEmailCode_post()
    {
        $userInfo = Request::parse()->authData['userData'];
        $data = Request::parse()->parsed;
        $email = $data['email'];
        $password = $data['password'];

        if (!EmailSender::validAddress($email) || !$password) {
            Response::reject(0x0201);
        }

        if ($userInfo['u_email'] == $email) {
            Response::reject(0x040D);
        }

        $result = $this->userModel->getInfoByEmail($email);
        if ($result) {
            Response::reject(0x0406);
        }

        $passwordCheckResult = $this->userModel->getInfoByPwd($userInfo['u_key'], $password);
        if (!$passwordCheckResult) {
            Response::reject(0x040C);
        }

        $this->sendVerification(EmailCode::CHANGE, $userInfo['u_key'], $email);

        Response::output([]);
    }

    public function changeEmail_post()
    {
        $userInfo = Request::parse()->authData['userData'];
        $data = Request::parse()->parsed;
        $email = trim($data['email']);
        $code = trim($data['code']);
        $password = $data['password'];
        $uKey = $userInfo['u_key'];
        if (!$email || !$code || !$password) {
            Response::reject(0x0201);
        }
        if (!EmailSender::validAddress($email)) {
            Response::reject(0x0201);
        }

        if (!$this->userModel->getInfoByPwd($uKey, $password)
            || $this->userModel->getInfoByEmail($email)
            || !$this->emailCodes->consume(EmailCode::CHANGE, $uKey, $email, $code)) {
            Response::reject(0x040C);
        }

        $updateData = [
            'u_email' => $email
        ];
        $this->userModel->updateUser($uKey, $updateData);
        Response::output([]);
    }

    public function addCommitEmail_post()
    {
        $userInfo = Request::parse()->authData['userData'];
        $data = Request::parse()->parsed;
        $uKey = $userInfo['u_key'];
        $email = $data['email'];

        if (!$email) {
            Response::reject(0x0201);
        }

        if (!EmailSender::validAddress($email)) {
            Response::reject(0x0201);
        }

        if ($email == $userInfo['u_email'] || $this->userModel->isCommitEmailExists($uKey, $email)) {
            Response::reject(0x0201);
        }

        if (!$this->userModel->addCommitEmail($uKey, $email)) {
            Response::reject(0x0405);
        }

        $this->sendVerification(EmailCode::COMMIT, $uKey, $email);

        Response::output([]);
    }

    public function resentCommitEmailCode_post()
    {
        $userInfo = Request::parse()->authData['userData'];
        $data = Request::parse()->parsed;
        $uKey = $userInfo['u_key'];
        $email = $data['email'];

        if (!$email) {
            Response::reject(0x0201);
        }

        if (!EmailSender::validAddress($email)) {
            Response::reject(0x0201);
        }

        if (!$this->userModel->isCommitEmailExists($uKey, $email)) {
            Response::reject(0x0201);
        }
        $this->sendVerification(EmailCode::COMMIT, $uKey, $email);

        Response::output([]);
    }

    private function sendVerification(string $purpose, string $user, string $email)
    {
        $code = $this->emailCodes->issue($purpose, $user, $email);
        if ($code === FALSE || !EmailSender::send(
            $email,
            '【CodeFever Community】验证电子邮件地址',
            EmailTemplate::verifyCode($code)
        )) {
            Response::reject(0x0405);
        }
    }

    public function deleteCommitEmail_post()
    {
        $uKey = Request::parse()->authData['userData']['u_key'];
        $data = Request::parse()->parsed;
        $ceKey = $data['id'] ?? NULL;

        if (!is_string($ceKey) || $ceKey === '') {
            Response::reject(0x0201);
        }

        $data = [
            'ce_status' => COMMON_STATUS_DELETE,
            'ce_deleted' => date('Y-m-d H:i:s')
        ];

        if (!$this->userModel->updateCommitEmail($uKey, $ceKey, $data)) {
            Response::reject(0x0405);
        }

        Response::output([]);
    }

    public function validationCommitEmailCode_post()
    {
        $uKey = Request::parse()->authData['userData']['u_key'];
        $data = Request::parse()->parsed;
        $ceKey = $data['id'] ?? NULL;
        $email = $data['email'] ?? NULL;
        $code = $data['code'] ?? NULL;

        if (!is_string($ceKey) || $ceKey === '' || !is_string($email) || $email === ''
            || (!is_string($code) && !is_int($code))) {
            Response::reject(0x0201);
        }

        $commitEmail = $this->userModel->getCommitEmail($uKey, $ceKey);
        if (!$commitEmail || $commitEmail['ce_email'] !== $email) {
            Response::reject(0x040C);
        }

        if ((int) $commitEmail['ce_is_check'] === GLOBAL_TRUE) {
            Response::output([]);
        }

        if (!$this->emailCodes->consume(EmailCode::COMMIT, $uKey, $commitEmail['ce_email'], $code)) {
            Response::reject(0x040C);
        }

        $data = [
            'ce_is_check' => GLOBAL_TRUE
        ];

        if (!$this->userModel->updateCommitEmail($uKey, $ceKey, $data)) {
            Response::reject(0x0405);
        }

        Response::output([]);
    }

    public function getMFAData_get()
    {
        $email = Request::parse()->authData['userData']['u_email'];
        $otpGenerator = new GoogleAuthenticator();
        $secret = $otpGenerator->createSecret();
        $authURL = 'otpauth://totp/Codefever-Community:' . $email . '?secret=' . $secret;

        $qrCode = QrCode::create($authURL)
            ->setEncoding(new Encoding('UTF-8'))
            ->setErrorCorrectionLevel(new ErrorCorrectionLevelLow())
            ->setSize(300)
            ->setMargin(10)
            ->setRoundBlockSizeMode(new RoundBlockSizeModeMargin())
            ->setForegroundColor(new Color(0, 0, 0))
            ->setBackgroundColor(new Color(255, 255, 255));

        $writer = new SvgWriter();
        $result = $writer->write($qrCode);

        Response::output([
            'image' => 'data:image/svg+xml;charset=utf-8;base64,' . base64_encode($result->getString()),
            'secret'=> $secret
        ]);
    }

    public function updateMFAData_post()
    {
        $uKey = Request::parse()->authData['userData']['u_key'];
        $data = Request::parse()->parsed;

        $secret = $data['secret'];
        $code1 = $data['code1'];
        $code2 = $data['code2'];

        if ($secret && $code1 && $code2) {
            $otpGenerator = new GoogleAuthenticator();
            if ($otpGenerator->verifyCode($secret, $code1, 5)) {
                if ($otpGenerator->verifyCode($secret, $code2, 5)) {
                    $this->userModel->setMFASecret($uKey, $secret);
                    Response::output([]);
                }
                Response::reject(0x0412);
            }
            Response::reject(0x0411);
        }

        Response::reject(0x0201);
    }

    public function revokeMFAData_post()
    {
        $uKey = Request::parse()->authData['userData']['u_key'];
        $this->userModel->setMFASecret($uKey, '');
        Response::output([]);
    }

    public function notifications_get()
    {
        $uKey = Request::parse()->authData['userData']['u_key'];
        $requestData = Request::parse()->query;
        $category = $requestData['category'];
        $page = $requestData['page'] ?: 1;

        if (!in_array($category,[
            NOTIFICATION_CATEGORY_ALL,
            NOTIFICATION_CATEGORY_UNREAD,
            NOTIFICATION_CATEGORY_SYSTEM,
            NOTIFICATION_CATEGORY_MENTION_ME
        ])) {
            Response::reject(0x0201);
        }

        $notifications = $this->notificationModel->listNotifications($uKey, $category, $page);
        $notifications = $this->notificationModel->normalizeNotifications($notifications);

        Response::output($notifications);
    }

    public function setNotificationRead_post()
    {
        $uKey = Request::parse()->authData['userData']['u_key'];
        $requestData = Request::parse()->parsed;
        $all = !!$requestData['all'];
        $nuKey = $requestData['id'];
        if (($all && $nuKey) || (!$all && !$nuKey)) {
            Response::reject(0x0201);
        }

        if (!$this->notificationModel->setRead($uKey, $all, $nuKey)) {
            Response::reject(0x0405);
        }

        Response::output([]);
    }

    public function deleteNotification_post()
    {
        $uKey = Request::parse()->authData['userData']['u_key'];
        $requestData = Request::parse()->parsed;
        $all = !!$requestData['all'];
        $nuKey = $requestData['id'];
        if (($all && $nuKey) || (!$all && !$nuKey)) {
            Response::reject(0x0201);
        }

        if (!$this->notificationModel->deleteReaded($uKey, $all, $nuKey)) {
            Response::reject(0x0405);
        }

        Response::output([]);
    }

    public function userNotificationSetting_post()
    {
        $userInfo = Request::parse()->authData['userData'];
        $uKey = $userInfo['u_key'];
        $requestData = Request::parse()->parsed;
        $offset = $requestData['offset'];

        if (!in_array($offset, [
            NOTIFICATION_STATUS_MR,
            NOTIFICATION_STATUS_EMAIL
        ])) {
            Response::reject(0x0201);
        }

        $data = [
            'u_updated' => date('Y-m-d H:i:s'),
            'u_notification_status' => $userInfo['u_notification_status'] ^ (1 << ($offset - 1))
        ];

        $this->db->where('u_key', $uKey);
        $this->db->update('users', $data);

        Response::output([]);
    }

    private function canReadNotificationTarget(string $uKey, int $type, string $target)
    {
        if ($type === NOTIFICATION_REFUSE_GROUP) {
            return $this->service->requestGroupPermission($target, $uKey, UserAccessController::UAC_REPO_READ);
        }
        return $type === NOTIFICATION_REFUSE_REPOSITORY
            && $this->service->requestRepositoryPermission($target, $uKey, UserAccessController::UAC_REPO_READ);
    }

    public function notificationRefused_get()
    {
        $uKey = Request::parse()->authData['userData']['u_key'];

        $notificationRefused = $this->notificationModel->listNotificationRefused($uKey);
        $notificationRefused = $this->notificationModel->normalizeNotificationsRefused($notificationRefused);

        // Membership can change after the preferences were saved.
        $visible = array_filter($notificationRefused, function ($item) use ($uKey) {
            return $this->canReadNotificationTarget($uKey, (int) $item['type'], $item['target']);
        });
        Response::output(array_values($visible));
    }

    public function setGroupOrRepoNotification_post()
    {
        $this->load->model('Repository_model', 'repositoryModel');

        $uKey = Request::parse()->authData['userData']['u_key'];
        $requestData = Request::parse()->parsed;
        $type = (int) $requestData['type'];
        $target = $requestData['target'];
        $open = !!$requestData['open'];

        if (!in_array($type, [
            NOTIFICATION_REFUSE_GROUP,
            NOTIFICATION_REFUSE_REPOSITORY
        ], TRUE) || !is_string($target) || !$target) {
            Response::reject(0x0201);
        }

        if (!$this->canReadNotificationTarget($uKey, $type, $target)) {
            Response::reject(0x0106);
        }

        if ($open) {
            if (!$this->notificationModel->setGroupOrRepoReceive($uKey, $type, $target)) {
                Response::reject(0x0405);
            }
        } else {
            if (!$this->notificationModel->setGroupOrRepoRefused($uKey, $type, $target)) {
                Response::reject(0x0405);
            }
        }

        Response::output([]);
    }
}

<?php

declare(strict_types=1);

namespace brightdesk\tagconsentbanner\controllers;

use brightdesk\tagconsentbanner\Plugin;
use brightdesk\tagconsentbanner\Settings;
use Craft;
use craft\db\Query;
use craft\web\Controller;
use yii\web\BadRequestHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;

final class LogController extends Controller
{
    protected array|bool|int $allowAnonymous = ['record'];

    public function beforeAction($action): bool
    {
        if ($action->id === 'record') {
            // The JSON-only anonymous endpoint enforces an exact Origin and
            // a custom request header. It does not need a Craft session.
            $this->enableCsrfValidation = false;
        }

        return parent::beforeAction($action);
    }

    public function actionRecord(): Response
    {
        $settings = Plugin::getInstance()->settings;
        if (!$settings->log) {
            throw new NotFoundHttpException();
        }

        $this->requirePostRequest();
        $request = $this->request;
        $headers = $request->getHeaders();
        if ($headers->get('Origin') !== $request->getHostInfo()
            || $headers->get('X-BrightDesk-Consent') !== '1') {
            throw new ForbiddenHttpException();
        }
        $body = $request->getRawBody();
        if (strlen($body) > 4096 || $request->getContentType() !== 'application/json') {
            throw new BadRequestHttpException();
        }
        try {
            $input = json_decode($body, true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new BadRequestHttpException();
        }

        $site = Craft::$app->getSites()->getCurrentSite();
        if (!is_array($input) || ($input['site'] ?? null) !== $site->uid
            || ($input['version'] ?? null) !== $settings->policyVersion
            || !is_string($input['id'] ?? null)
            || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $input['id'])
            || !is_array($input['granted'] ?? null)) {
            throw new BadRequestHttpException();
        }

        $enabled = $settings->enabled();
        $granted = [];
        foreach (Settings::CATEGORIES as $category) {
            if (!is_bool($input['granted'][$category] ?? null)) {
                throw new BadRequestHttpException();
            }
            $granted[$category] = in_array($category, $enabled, true) && $input['granted'][$category];
        }
        $grantedCount = count(array_filter($granted));
        $date = gmdate('Y-m-d H:i:s');
        $ip = $request->getUserIP();
        $hash = $ip
            ? hash_hmac('sha256', substr($date, 0, 10) . '|' . $site->uid . '|' . $ip, Craft::$app->getConfig()->getGeneral()->securityKey)
            : '';

        Craft::$app->getDb()->createCommand()->upsert(Plugin::TABLE, $granted + [
            'eventUid' => $input['id'],
            'recordedAt' => $date,
            'siteUid' => $site->uid,
            'siteName' => $site->name,
            'decision' => $grantedCount === 0 ? 'reject' : ($grantedCount === count($enabled) ? 'accept' : 'custom'),
            'policyVersion' => $settings->policyVersion,
            'ipHash' => $hash,
        ], false)->execute();

        return $this->asJson(['saved' => true]);
    }

    public function actionIndex(): Response
    {
        $plugin = $this->reviewAccess();
        $before = max(0, (int)$this->request->getQueryParam('before'));
        $query = $this->records((int)$plugin->settings->retentionDays);
        if ($before > 0) {
            $query->andWhere(['<', 'id', $before]);
        }
        $records = $query->limit(51)->all();
        $hasMore = count($records) > 50;
        $records = array_slice($records, 0, 50);
        return $this->renderTemplate('tag-consent-banner/log', [
            'records' => $records,
            'before' => $hasMore ? end($records)['id'] : null,
            'retentionDays' => $plugin->settings->retentionDays,
        ]);
    }

    public function actionExport(): Response
    {
        $plugin = $this->reviewAccess();
        $this->requirePostRequest();
        $stream = fopen('php://temp', 'w+b');
        $columns = ['recordedAt', 'siteName', 'siteUid', 'decision', 'policyVersion', 'analytics', 'marketing', 'preferences', 'ipHash', 'eventUid'];
        fputcsv($stream, $columns, ',', '"', '');
        foreach ($this->records((int)$plugin->settings->retentionDays)->each(250) as $row) {
            $values = [];
            foreach ($columns as $column) {
                $value = is_bool($row[$column]) ? (string)(int)$row[$column] : (string)$row[$column];
                $values[] = preg_match('/^(?:[\t\r\n]|\s*[=+@-])/u', $value) ? "'" . $value : $value;
            }
            fputcsv($stream, $values, ',', '"', '');
        }
        rewind($stream);
        $this->response->getHeaders()->set('Cache-Control', 'no-store, private');
        return $this->response->sendStreamAsFile($stream, 'consent-log.csv', ['mimeType' => 'text/csv; charset=UTF-8']);
    }

    private function reviewAccess(): Plugin
    {
        $this->requireCpRequest();
        $this->requireAdmin();
        return Plugin::getInstance();
    }

    private function records(int $days): Query
    {
        return (new Query())
            ->from(Plugin::TABLE)
            ->where(['>=', 'recordedAt', gmdate('Y-m-d H:i:s', time() - $days * 86400)])
            ->orderBy(['id' => SORT_DESC]);
    }
}

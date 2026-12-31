<?php
namespace verbb\patrol\services;

use verbb\patrol\Patrol;
use verbb\patrol\db\Table;

use Craft;
use craft\base\Component;
use craft\db\Query;
use craft\helpers\Db;
use craft\helpers\UrlHelper;
use craft\web\Request;

use yii\base\ErrorException;
use yii\base\Exception;
use yii\base\InvalidConfigException;
use yii\db\IntegrityException;
use yii\validators\IpValidator;
use yii\web\HttpException;

use Closure;
use Throwable;

class Service extends Component
{
    // Constants
    // =========================================================================

    private const INSECURE_SAMPLE_ACCESS_TOKEN = 'gecpqdfbfhvtnwjmfnazdejtvtraguvu';


    // Properties
    // =========================================================================

    protected array $dynamicParams = [];


    // Public Methods
    // =========================================================================

    public function allow(): void
    {
        $settings = Patrol::$plugin->getSettings();
        $request = Craft::$app->getRequest();
        $requestToken = $request->getQueryParam('access');

        if (!is_string($requestToken) || empty($requestToken) || $requestToken === self::INSECURE_SAMPLE_ACCESS_TOKEN || !in_array($requestToken, $settings->maintenanceModeAccessTokens, true)) {
            return;
        }

        if (!$this->_isCanonicalMaintenanceAccessRequest($request)) {
            $this->_redirectWithoutAccessToken($request);

            return;
        }

        $requestingIp = $this->getRequestingIp();

        if ($requestingIp !== '' && !in_array($requestingIp, $settings->maintenanceModeAuthorizedIps, true)) {
            $this->addTokenAuthorizedIp($requestingIp);
        }

        $this->_redirectWithoutAccessToken($request);
    }

    /**
     * Returns the IP addresses authorized through an access token.
     *
     * These are kept in the database rather than plugin settings, so they work when project config is read-only
     * and don't replace a `maintenanceModeAuthorizedIps` list set in `config/patrol.php`.
     */
    public function getTokenAuthorizedIps(): array
    {
        if (!$this->_canUseAuthorizedIpsTable()) {
            return [];
        }

        return (new Query())
            ->select(['ip'])
            ->from(Table::AUTHORIZED_IPS)
            ->orderBy(['dateCreated' => SORT_ASC, 'id' => SORT_ASC])
            ->column();
    }

    public function isTokenAuthorizedIp(string $ip): bool
    {
        if ($ip === '' || !$this->_canUseAuthorizedIpsTable()) {
            return false;
        }

        return (new Query())
            ->from(Table::AUTHORIZED_IPS)
            ->where(['ip' => $ip])
            ->exists();
    }

    public function addTokenAuthorizedIp(string $ip): bool
    {
        if ($ip === '') {
            return false;
        }

        // The table only exists once Patrol's migrations have run, which can lag behind a deployment.
        if (!$this->_canUseAuthorizedIpsTable()) {
            Patrol::error('Unable to authorize “{ip}” until Patrol’s database migrations have been run.', ['ip' => $ip]);

            return false;
        }

        if ($this->isTokenAuthorizedIp($ip)) {
            return true;
        }

        try {
            Db::insert(Table::AUTHORIZED_IPS, ['ip' => $ip]);
        } catch (IntegrityException) {
            // A concurrent request for the same IP has already stored it.
        }

        return true;
    }

    public function removeTokenAuthorizedIp(string $ip): bool
    {
        if (!$this->_canUseAuthorizedIpsTable()) {
            return false;
        }

        return Db::delete(Table::AUTHORIZED_IPS, ['ip' => $ip]) > 0;
    }

    public function clearTokenAuthorizedIps(): int
    {
        if (!$this->_canUseAuthorizedIpsTable()) {
            return 0;
        }

        return Db::delete(Table::AUTHORIZED_IPS);
    }

    /**
     * @throws ErrorException
     * @throws HttpException
     * @throws Exception
     * @throws InvalidConfigException
     * @throws Throwable
     */
    public function watch(): void
    {
        $this->handleRouting();
        $this->handleSslRouting();
        $this->handleMaintenanceMode();
    }

    /**
     * @throws ErrorException
     * @throws Exception
     * @throws InvalidConfigException
     */
    public function handleRouting(): void
    {
        $settings = Patrol::$plugin->getSettings();
        $request = Craft::$app->getRequest();

        if (!is_string($settings->primaryDomain) || empty($settings->primaryDomain)) {
            return;
        }

        $primaryDomain = mb_strtolower(trim($settings->primaryDomain));
        $requestedDomain = mb_strtolower(trim(Craft::$app->getRequest()->getHostName()));

        if (empty($primaryDomain) || $primaryDomain === '*') {
            return;
        }

        if ($primaryDomain === $requestedDomain) {
            return;
        }

        $scheme = $request->getIsSecureConnection() ? 'https://' : 'http://';
        $requestUrl = '/' . ltrim($request->getUrl(), '/\\');
        $redirectUrl = $scheme . $primaryDomain . $requestUrl;

        Craft::$app->getResponse()->redirect($redirectUrl, $settings->redirectStatusCode);
        Craft::$app->end();
    }

    /**
     * Forces SSL based on restricted URLs
     * The environment settings take priority over those defined in the control panel
     *
     * @return bool
     *
     * @throws ErrorException
     * @throws Exception
     * @throws InvalidConfigException
     * @throws Throwable
     */
    public function handleSslRouting(): bool
    {
        $settings = Patrol::$plugin->getSettings();
        $request = Craft::$app->getRequest();
        $view = Craft::$app->getView();

        if ($settings->sslRoutingEnabled && !$request->getIsConsoleRequest()) {
            // Decode the path once for matching while preserving the external base path.
            $requestedPath = explode('?', $request->getUrl(), 2)[0];
            $requestedPath = $this->_normalizeUrlPath($requestedPath);
            $restrictedUrls = $settings->sslRoutingRestrictedUrls;

            if (!$request->isSecureConnection) {
                foreach ($restrictedUrls as $restrictedUrl) {
                    // Parse dynamic variables like /{cpTrigger}
                    if (stripos($restrictedUrl, '{') !== false) {
                        $restrictedUrl = $view->renderObjectTemplate($restrictedUrl, $this->getDynamicParams());
                    }

                    $restrictedUrl = $this->_normalizeUrlPath($restrictedUrl);

                    if (stripos($requestedPath, $restrictedUrl) === 0) {
                        $this->forceSsl();
                    }
                }

                return true;
            }
        }

        return false;
    }

    /**
     * Returns a list of dynamic parameters and their values that can be used in restricted area settings
     *
     * @return array
     *
     * @throws Exception
     */
    protected function getDynamicParams(): array
    {
        if (!$this->dynamicParams) {
            $this->dynamicParams = [
                'siteUrl' => UrlHelper::siteUrl(),
                'cpTrigger' => Craft::$app->getConfig()->getGeneral()->cpTrigger,
                'actionTrigger' => Craft::$app->getConfig()->getGeneral()->actionTrigger,
            ];
        }

        return $this->dynamicParams;
    }

    /**
     * Redirects to the HTTPS version of the requested URL
     *
     * @throws ErrorException
     * @throws Exception
     * @throws InvalidConfigException
     * @throws Throwable
     */
    protected function forceSsl(): void
    {
        $settings = Patrol::$plugin->getSettings();
        $request = Craft::$app->getRequest();
        $view = Craft::$app->getView();

        // Define and trim base URL
        $baseUrl = trim($settings->sslRoutingBaseUrl);

        // Parse dynamic params in SSL routing URL
        if (mb_stripos($baseUrl, '{') !== false) {
            $baseUrl = $view->renderObjectTemplate($settings->sslRoutingBaseUrl, $this->getDynamicParams());
        }

        // Protect against invalid base URL
        if (empty($baseUrl) || $baseUrl == '/') {
            $baseUrl = trim($request->hostInfo);
        }

        // Define and trim URI to append to the base URL
        $requestUri = trim($request->getUrl());

        // Base URL should now be set to 'http://domain.ext' or 'http://domain.ext/'
        // Request URI can could be empty or '/page?key=val'

        // Define the final URL formed by the host portion and the URI portion
        $url = sprintf('%s%s', rtrim($baseUrl, '/'), $requestUri);

        // Ensure https is used
        $url = str_replace('http:', 'https:', $url);

        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            throw new ErrorException(
                Craft::t('patrol', '{url} is not a valid URL', ['url' => $url])
            );
        }

        Craft::$app->getResponse()->redirect($url, $settings->redirectStatusCode);
        Craft::$app->end();
    }

    /**
     * Restricts accessed based on authorizedIps
     *
     * @return bool
     *
     * @throws HttpException
     * @throws InvalidConfigException
     */
    public function handleMaintenanceMode(): ?bool
    {
        $settings = Patrol::$plugin->getSettings();

        // Authorize logged in admins on the fly
        if ($this->doesCurrentUserHaveAccess()) {
            return true;
        }

        if (Craft::$app->getRequest()->isSiteRequest && $settings->maintenanceModeEnabled) {
            $requestingIp = $this->getRequestingIp();
            $authorizedIps = $settings->maintenanceModeAuthorizedIps;
            $maintenanceUrl = $settings->maintenanceModePageUrl;

            if ($maintenanceUrl == Craft::$app->getRequest()->getUrl()) {
                return true;
            }

            if (is_array($authorizedIps) && in_array($requestingIp, $authorizedIps, true)) {
                return true;
            }

            // Only query token-authorized IPs once the configured list has not matched.
            if ($this->isTokenAuthorizedIp($requestingIp)) {
                return true;
            }

            $this->forceRedirect($maintenanceUrl);
        }

        return false;
    }

    /**
     * Returns whether the current user has access during maintenance mode
     */
    protected function doesCurrentUserHaveAccess(): bool
    {
        // Admins have access by default
        if (Craft::$app->getUser()->getIsAdmin()) {
            return true;
        }

        // User has the right permission
        if (Craft::$app->getUser()->checkPermission('patrolMaintenanceModeBypass')) {
            return true;
        }

        return false;
    }

    /**
     * Resolves a client address without trusting caller-supplied proxy headers by default.
     */
    public function getRequestingIp(): string
    {
        return $this->_getTrustedClientIp(Craft::$app->getRequest());
    }

    /**
     * @param string $redirectTo
     *
     * @throws HttpException
     */
    protected function forceRedirect(string $redirectTo = ''): void
    {
        $settings = Patrol::$plugin->getSettings();

        if (empty($redirectTo)) {
            $this->runDefaultBehavior();
        }

        Craft::$app->getResponse()->redirect($redirectTo, $settings->redirectStatusCode);
        Craft::$app->end();
    }

    /**
     * @throws HttpException
     */
    protected function runDefaultBehavior(): void
    {
        $settings = Patrol::$plugin->getSettings();

        throw new HttpException($settings->maintenanceModeResponseStatusCode);
    }

    /**
     * Parses authorizedIps to ensure they are valid even when created from a string
     *
     * @param array|string $ips
     *
     * @return array
     */
    public function parseAuthorizedIps($ips): array
    {
        $ips = trim($ips);

        if (is_string($ips) && !empty($ips)) {
            $ips = explode(PHP_EOL, $ips);
        }

        return $this->filterOutArrayValues($ips, function($val) {
            return preg_match('/^[0-9\.\*]{5,15}$/i', $val);
        });
    }

    /**
     * Filters out array values by using a custom filter
     *
     * @param array|string|null $values
     * @param Closure|null $filter
     * @param bool $preserveKeys
     *
     * @return array
     */
    protected function filterOutArrayValues($values = null, ?Closure $filter = null, bool $preserveKeys = false): array
    {
        $data = [];

        if (is_array($values) && count($values)) {
            foreach ($values as $key => $value) {
                $value = trim($value);

                if (!empty($value) && is_callable($filter) && $filter($value)) {
                    $data[$key] = $value;
                }
            }

            if (!$preserveKeys) {
                $data = array_values($data);
            }
        }

        return $data;
    }

    /**
     * Parse restricted areas to ensure they are valid even when created from a string
     *
     * @param array|string $areas
     *
     * @return array
     */
    public function parseRestrictedAreas($areas): array
    {
        if (is_string($areas) && !empty($areas)) {
            $areas = trim($areas);
            $areas = explode(PHP_EOL, $areas);
        }

        return $this->filterOutArrayValues($areas, function($val) {
            $valid = preg_match('/^[\/\{\}a-z\_\-\?\=]{1,255}$/i', $val);

            if (!$valid) {
                return false;
            }

            return true;
        });
    }


    // Private Methods
    // =========================================================================

    private function _canUseAuthorizedIpsTable(): bool
    {
        // Patrol runs before Craft's own pending-update checks, so avoid querying a table that may not exist yet.
        return !Craft::$app->getPlugins()->isPluginUpdatePending(Patrol::$plugin);
    }

    private function _normalizeUrlPath(string $path): string
    {
        $path = preg_replace('/\/+/', '/', urldecode($path)) ?? '';

        return '/' . ltrim($path, '/');
    }

    private function _isCanonicalMaintenanceAccessRequest(Request $request): bool
    {
        if (!$request->getIsSecureConnection()) {
            return false;
        }

        $primaryDomain = mb_strtolower(trim(Patrol::$plugin->getSettings()->primaryDomain));

        return $primaryDomain === '' || $primaryDomain === '*' || $primaryDomain === mb_strtolower(trim($request->getHostName()));
    }

    private function _redirectWithoutAccessToken(Request $request): void
    {
        $settings = Patrol::$plugin->getSettings();
        $requestUrl = '/' . ltrim($this->_removeAccessTokenFromUrl($request->getUrl()), '/\\');
        $primaryDomain = trim($settings->primaryDomain);

        if ($primaryDomain !== '' && $primaryDomain !== '*') {
            $baseUrl = 'https://' . $primaryDomain;
        } else {
            $baseUrl = preg_replace('/^http:/i', 'https:', trim((string)$request->getHostInfo())) ?? '';
        }

        $redirectUrl = rtrim($baseUrl, '/') . $requestUrl;

        if (!filter_var($redirectUrl, FILTER_VALIDATE_URL)) {
            throw new ErrorException(
                Craft::t('patrol', '{url} is not a valid URL', ['url' => $redirectUrl])
            );
        }

        $response = Craft::$app->getResponse();
        $response->setNoCacheHeaders();
        $response->getHeaders()->set('Referrer-Policy', 'no-referrer');
        $response->redirect($redirectUrl, 302);

        Craft::$app->end();
    }

    private function _removeAccessTokenFromUrl(string $url): string
    {
        [$url, $fragment] = array_pad(explode('#', $url, 2), 2, null);
        $queryPosition = strpos($url, '?');

        if ($queryPosition === false) {
            return $url . ($fragment !== null ? '#' . $fragment : '');
        }

        $path = substr($url, 0, $queryPosition);
        $query = substr($url, $queryPosition + 1);
        $querySeparators = (string)ini_get('arg_separator.input') ?: '&';
        $parts = preg_split('/([' . preg_quote($querySeparators, '/') . '])/', $query, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        $cleanQuery = '';
        $hasPart = false;

        foreach ($parts as $index => $part) {
            if ($index % 2 !== 0 || $this->_isAccessTokenQueryPart($part)) {
                continue;
            }

            if ($hasPart) {
                $cleanQuery .= $parts[$index - 1] ?? '&';
            }

            $cleanQuery .= $part;
            $hasPart = true;
        }

        if ($cleanQuery !== '') {
            $path .= '?' . $cleanQuery;
        }

        return $path . ($fragment !== null ? '#' . $fragment : '');
    }

    private function _isAccessTokenQueryPart(string $part): bool
    {
        $key = urldecode(explode('=', $part, 2)[0]);
        $key = explode("\0", $key, 2)[0];

        return $key === 'access' || preg_match('/^access\[[^\]]*\]/', $key) === 1;
    }

    /**
     * Forwarded addresses are accepted only from a concrete proxy range that also permits the header.
     */
    private function _getTrustedClientIp(Request $request): string
    {
        $remoteIp = $request->getRemoteIP();

        if (!$remoteIp) {
            return '';
        }

        $trustedHeaders = $this->_trustedHeadersForPeer($request, $remoteIp);

        foreach ($request->ipHeaders as $header) {
            if (!in_array(mb_strtolower($header), $trustedHeaders, true)) {
                continue;
            }

            $value = $request->getHeaders()->get($header);

            if (is_string($value) && ($clientIp = $this->_clientIpFromHeader($value, $request->trustedHosts))) {
                return $clientIp;
            }
        }

        return $remoteIp;
    }

    private function _trustedHeadersForPeer(Request $request, string $remoteIp): array
    {
        $validator = new IpValidator();

        foreach ($request->trustedHosts as $cidr => $headers) {
            if (!is_array($headers)) {
                $cidr = $headers;
                $headers = $request->secureHeaders;
            }

            // Universal ranges, including Craft's default `any`, are not an explicit proxy boundary.
            if (!$this->_isConcreteTrustedRange($cidr)) {
                continue;
            }

            $validator->setRanges($cidr);

            if ($validator->validate($remoteIp)) {
                return array_map('mb_strtolower', $headers);
            }
        }

        return [];
    }

    private function _clientIpFromHeader(string $value, array $trustedHosts): ?string
    {
        $ips = preg_split('/\s*,\s*/', trim($value), -1, PREG_SPLIT_NO_EMPTY);

        if (!$ips) {
            return null;
        }

        $trustedRanges = [];

        foreach ($trustedHosts as $cidr => $headers) {
            $range = is_array($headers) ? $cidr : $headers;

            if ($this->_isConcreteTrustedRange($range)) {
                $trustedRanges[] = $range;
            }
        }

        $validator = new IpValidator();
        $clientIp = null;

        foreach (array_reverse($ips) as $ip) {
            $ip = trim($ip);

            if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
                break;
            }

            $clientIp = $ip;
            $validator->setRanges($trustedRanges);

            if (!$trustedRanges || !$validator->validate($ip)) {
                break;
            }
        }

        return $clientIp;
    }

    private function _isConcreteTrustedRange(mixed $range): bool
    {
        return is_string($range) && !in_array(mb_strtolower(trim($range)), ['*', 'any', 'ipv4', 'ipv6', '0.0.0.0/0', '::/0'], true);
    }
}

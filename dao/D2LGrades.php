<?php
namespace Grades\D2L;


class Grades {

    private $tool;
    private $site_id;

    public function __construct($tool, $site_id) {

        $this->tool = $tool;
        $this->site_id = $site_id;
    }

    private function buildUrl($path) {
        $baseUrl = rtrim($this->tool['middleware_url'], '/');
        $normalizedPath = '/'.ltrim($path, '/');
        return $baseUrl.$normalizedPath;
    }

    private function fetchUrl($url, $maxRetries = 3, $initialBackoffMs = 250, $timeoutSeconds = 20) {
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return [
                'success' => 0,
                'msg' => 'invalid url',
                'status' => 0,
                'body' => null,
            ];
        }

        $attempt = 0;
        $lastError = 'request failed';
        $username = isset($this->tool['middleware_username']) ? $this->tool['middleware_username'] : '';
        $password = isset($this->tool['middleware_password']) ? $this->tool['middleware_password'] : '';

        while ($attempt <= $maxRetries) {
            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_CONNECTTIMEOUT => $timeoutSeconds,
                CURLOPT_TIMEOUT => $timeoutSeconds,
                CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
                CURLOPT_USERPWD => $username.':'.$password,
                CURLOPT_HTTPHEADER => ['Accept: application/json, text/plain, */*'],
            ]);

            $body = curl_exec($ch);
            $curlErrNo = curl_errno($ch);
            $curlError = curl_error($ch);
            $httpStatus = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            $shouldRetry = false;

            if ($curlErrNo !== 0) {
                $lastError = $curlError ?: 'network error';
                $shouldRetry = true;
            } else if ($httpStatus >= 200 && $httpStatus < 300) {
                $decodedBody = json_decode($body, true);
                if (json_last_error() !== JSON_ERROR_NONE || !is_array($decodedBody)) {
                    return [
                        'success' => 0,
                        'msg' => 'invalid json response',
                        'status' => $httpStatus,
                        'body' => null,
                    ];
                }

                return [
                    'success' => isset($decodedBody['status']) && $decodedBody['status'] === "success" ? 1 : 0,
                    'msg' => 'ok',
                    'status' => $httpStatus,
                    'body' => $decodedBody['data'],
                ];
            } else {
                $lastError = 'http status '.$httpStatus;
                if ($httpStatus == 429 || ($httpStatus >= 500 && $httpStatus < 600)) {
                    $shouldRetry = true;
                }
            }

            if (!$shouldRetry || $attempt === $maxRetries) {
                break;
            }

            $delayMs = $initialBackoffMs * (1 << $attempt);
            usleep($delayMs * 1000);
            $attempt++;
        }

        return [
            'success' => 0,
            'msg' => $lastError,
            'status' => isset($httpStatus) ? $httpStatus : 0,
            'body' => null,
        ];
    }

    # Fetches the default setup for grades
    # GET /d2l/api/le/(version)/(orgUnitId)/grades/
    public function getGrades() {
        return $this->fetchUrl($this->buildUrl('/grade/org/'.$this->site_id.'/items'));
    }

    # Retrieve the grades configuration for the org unit.
    # GET /d2l/api/le/(version)/(orgUnitId)/grades/setup/
    public function getGradesSetup() {
        return $this->fetchUrl($this->buildUrl('/grade/org/'.$this->site_id.'/setup'));
    }

    # Retrieve a list of all grade categories for a provided org unit.
    # GET /d2l/api/le/(version)/(orgUnitId)/grades/categories/
    public function getGradesCategories() {
        return $this->fetchUrl($this->buildUrl('/grade/org/'.$this->site_id.'/categories'));
    }

    # Retrieve the grade values for a specific grade object.
    # GET /d2l/api/le/(version)/(orgUnitId)/grades/(gradeId)/values/
    public function getGradeValues($gradeobj) {
        $gradeobj = urlencode($gradeobj);
        return $this->fetchUrl($this->buildUrl('/grade/org/'.$this->site_id.'/values/'.$gradeobj));
    }

    # Retrieve the grade exemptions for a specific grade object.
    # GET /d2l/api/le/(version)/(orgUnitId)/grades/(gradeId)/exemptions/
    public function getGradeExemptions($gradeobj) {
        $gradeobj = urlencode($gradeobj);
        return $this->fetchUrl($this->buildUrl('/grade/org/'.$this->site_id.'/exemptions/'.$gradeobj));
    }

    public function getHealthStatus() {

        $grading_system = null;
        $is_null_grade_zero = false;

        # Is your gradeboook weighted
        $gradesSetup = $this->getGradesSetup();
        if ($gradesSetup['success'] == 1) {
            $grading_system = $gradesSetup['body']['GradingSystem'];
            $is_null_grade_zero = $gradesSetup['body']['IsNullGradeZero'];
        }

        # Weighted calculation is > 100%
        $weightedCalculation = -1;
        $gradeCategories = $this->getGradesCategories();
        $gradeItems = $this->getGrades();

        if ($gradeCategories['success'] == 1 && $gradeItems['success'] == 1) {
            $totalWeight = 0;

            # get the weight of all the categories and used in final grade
            foreach ($gradeCategories['body'] as $category) {
                if (isset($category['Weight'])
                    && $category['ExcludeFromFinalGrade'] === false) {
                    $totalWeight += floatval($category['Weight']);
                }
            }

            # and grade items not under a category (CategoryId = 0) it is numeric and not a bonus question
            foreach ($gradeItems['body'] as $gradeItem) {
                $has_weight = isset($gradeItem['Weight']);
                $no_category = $gradeItem['CategoryId'] == 0;
                $is_numeric = $gradeItem['GradeType'] === 'Numeric';
                $not_excluded = isset($gradeItem['ExcludeFromFinalGradeCalculation']) && $gradeItem['ExcludeFromFinalGradeCalculation'] === false;
                $not_bonus = isset($gradeItem['IsBonus']) && $gradeItem['IsBonus'] == false;

                if ($has_weight && $no_category && $is_numeric && $not_excluded && $not_bonus) {
                    $totalWeight += floatval($gradeItem['Weight']);
                }
            }

            $weightedCalculation = $totalWeight;
        }

        # TODO :'final_grade_contains_null'
        # Use the grade values for each item for each student
        #     minus the exception list for each gradeitem

        return ['success' => 1,
                'msg' => 'ok',
                'body' => [
                    'grading_system' => $grading_system,
                    'is_null_grade_zero' => $is_null_grade_zero,
                    'final_calculated_weight' => $weightedCalculation,
                    'final_grade_contains_null' => 'not implemented yet',
                ]
            ];
    }
}
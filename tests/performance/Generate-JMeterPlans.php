<?php

// Generates self-contained JMeter CLI plans; does not connect to a database.
function xml(string $value): string
{
    return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

function assertion(string $name, string $script): string
{
    return '<JSR223Assertion guiclass="TestBeanGUI" testclass="JSR223Assertion" testname="'.xml($name).'" enabled="true">'
        .'<stringProp name="scriptLanguage">groovy</stringProp><stringProp name="parameters"/>'
        .'<stringProp name="filename"/><stringProp name="cacheKey">true</stringProp><stringProp name="script">'.xml($script).'</stringProp>'
        .'</JSR223Assertion><hashTree/>';
}

function sampler(string $name, string $path, string $method = 'GET', array $arguments = [], bool $redirects = false): string
{
    $args = '';
    foreach ($arguments as $key => $value) {
        $args .= '<elementProp name="'.xml($key).'" elementType="HTTPArgument">'
            .'<boolProp name="HTTPArgument.always_encode">true</boolProp><stringProp name="Argument.value">'.xml($value).'</stringProp>'
            .'<stringProp name="Argument.metadata">=</stringProp><boolProp name="HTTPArgument.use_equals">true</boolProp>'
            .'<stringProp name="Argument.name">'.xml($key).'</stringProp></elementProp>';
    }
    return '<HTTPSamplerProxy guiclass="HttpTestSampleGui" testclass="HTTPSamplerProxy" testname="'.xml($name).'" enabled="true">'
        .'<elementProp name="HTTPsampler.Arguments" elementType="Arguments"><collectionProp name="Arguments.arguments">'.$args.'</collectionProp></elementProp>'
        .'<stringProp name="HTTPSampler.domain">127.0.0.1</stringProp><stringProp name="HTTPSampler.port">8011</stringProp>'
        .'<stringProp name="HTTPSampler.protocol">http</stringProp><stringProp name="HTTPSampler.contentEncoding">UTF-8</stringProp>'
        .'<stringProp name="HTTPSampler.path">'.xml($path).'</stringProp><stringProp name="HTTPSampler.method">'.$method.'</stringProp>'
        .'<boolProp name="HTTPSampler.follow_redirects">'.($redirects ? 'true' : 'false').'</boolProp>'
        .'<boolProp name="HTTPSampler.auto_redirects">false</boolProp><boolProp name="HTTPSampler.use_keepalive">true</boolProp>'
        .'<boolProp name="HTTPSampler.DO_MULTIPART_POST">false</boolProp><boolProp name="HTTPSampler.image_parser">false</boolProp>'
        .'<stringProp name="HTTPSampler.implementation">HttpClient4</stringProp><stringProp name="HTTPSampler.connect_timeout">10000</stringProp>'
        .'<stringProp name="HTTPSampler.response_timeout">30000</stringProp></HTTPSamplerProxy>';
}

foreach (['TC11', 'TC13'] as $case) {
    $low = $case === 'TC13';
    $arguments = $low ? ['status' => 'low'] : [];
    $validation = <<<'GROOVY'
assert prev.getResponseCode() == '200' : 'Expected HTTP 200 without an authentication redirect'
def doc = org.jsoup.Jsoup.parse(prev.getResponseDataAsString())
assert doc.select('form[action$="/logout"]').size() == 1 : 'Authenticated logout control missing'
assert doc.select('input[name="password"]').isEmpty() : 'Login page returned'
assert doc.text().contains('Stock Monitoring') : 'Stock listing missing'
assert doc.text().contains('EXPECTED_TOTAL matching products') : 'Wrong filtered total'
def rows = doc.select('table.catalog-table tbody tr')
assert rows.size() == 15 : 'Expected 15 stock records'
def seen = [] as Set
rows.each { row ->
    def sku = row.select('small.sku').text()
    assert sku ==~ /PERF-\d{4}/ : 'Unexpected product SKU'
    assert seen.add(sku) : 'Duplicate product in page'
    def number = sku.substring(5).toInteger()
    def quantity = row.select('td.quantity').text().toInteger()
    def reorder = row.select('td.reorder').text().toInteger()
    assert reorder == 10 : 'Unexpected reorder level'
    def expected = number <= 100 ? 0 : number <= 300 ? 5 : number <= 400 ? 10 : 15
    assert quantity == expected : 'Quantity does not match seeded product'
    LOW_CHECK
}
GROOVY;
    $validation = str_replace(['EXPECTED_TOTAL', 'LOW_CHECK'], [$low ? '300' : '1000', $low
        ? "assert quantity > 0 && quantity <= reorder : 'Incorrect low-stock result'; assert number >= 101 && number <= 400 : 'Excluded SKU appeared'"
        : "assert number >= 1 && number <= 1000 : 'SKU outside fixture range'"], $validation);
    $plan = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
        .'<jmeterTestPlan version="1.2" properties="5.0" jmeter="5.6.3"><hashTree>'
        .'<TestPlan guiclass="TestPlanGui" testclass="TestPlan" testname="'.$case.' VendorSync isolated benchmark" enabled="true">'
        .'<stringProp name="TestPlan.comments">1 user, 1 warm-up, exactly 100 measured authenticated GET requests. Setup samples have separate labels.</stringProp>'
        .'<boolProp name="TestPlan.functional_mode">false</boolProp><boolProp name="TestPlan.serialize_threadgroups">true</boolProp>'
        .'<elementProp name="TestPlan.user_defined_variables" elementType="Arguments"><collectionProp name="Arguments.arguments"/></elementProp></TestPlan><hashTree>'
        .'<ThreadGroup guiclass="ThreadGroupGui" testclass="ThreadGroup" testname="One authenticated user" enabled="true">'
        .'<stringProp name="ThreadGroup.on_sample_error">continue</stringProp>'
        .'<elementProp name="ThreadGroup.main_controller" elementType="LoopController" guiclass="LoopControlPanel" testclass="LoopController" testname="Outer once" enabled="true">'
        .'<boolProp name="LoopController.continue_forever">false</boolProp><stringProp name="LoopController.loops">1</stringProp></elementProp>'
        .'<stringProp name="ThreadGroup.num_threads">1</stringProp><stringProp name="ThreadGroup.ramp_time">1</stringProp>'
        .'<boolProp name="ThreadGroup.scheduler">false</boolProp><boolProp name="ThreadGroup.same_user_on_next_iteration">true</boolProp></ThreadGroup><hashTree>'
        .'<CookieManager guiclass="CookiePanel" testclass="CookieManager" testname="Session cookies" enabled="true"><collectionProp name="CookieManager.cookies"/>'
        .'<boolProp name="CookieManager.clearEachIteration">false</boolProp><boolProp name="CookieManager.controlledByThreadGroup">false</boolProp>'
        .'<stringProp name="CookieManager.policy">standard</stringProp></CookieManager><hashTree/>';
    $plan .= sampler('Setup login form', '/login').'<hashTree>'
        .'<RegexExtractor guiclass="RegexExtractorGui" testclass="RegexExtractor" testname="Extract CSRF token" enabled="true">'
        .'<stringProp name="RegexExtractor.useHeaders">false</stringProp><stringProp name="RegexExtractor.refname">csrf</stringProp>'
        .'<stringProp name="RegexExtractor.regex">name=&quot;_token&quot; value=&quot;([^&quot;]+)&quot;</stringProp>'
        .'<stringProp name="RegexExtractor.template">$1$</stringProp><stringProp name="RegexExtractor.default">MISSING</stringProp>'
        .'<stringProp name="RegexExtractor.match_number">1</stringProp></RegexExtractor><hashTree/>'
        .assertion('Require login page and CSRF token', "if (prev.getResponseCode() != '200' || vars.get('csrf') == 'MISSING') { prev.setStopThread(true); AssertionResult.setFailure(true); AssertionResult.setFailureMessage('Login form or CSRF token unavailable'); }")
        .'</hashTree>';
    $plan .= sampler('Setup authenticate', '/login', 'POST', ['_token' => '${csrf}', 'email' => 'stock-benchmark@example.test', 'password' => 'StockBenchmark-Only-2026!'], true).'<hashTree>'
        .assertion('Require authenticated session', "def doc = org.jsoup.Jsoup.parse(prev.getResponseDataAsString()); if (prev.getResponseCode() != '200' || doc.select('form[action\$=\"/logout\"]').isEmpty()) { prev.setStopThread(true); AssertionResult.setFailure(true); AssertionResult.setFailureMessage('Authentication failed'); }")
        .'</hashTree>';
    $plan .= sampler('Warmup', '/stocks', 'GET', $arguments).'<hashTree>'.assertion('Validate warm-up listing', $validation).'</hashTree>';
    $plan .= '<LoopController guiclass="LoopControlPanel" testclass="LoopController" testname="Exactly 100 measured requests" enabled="true">'
        .'<boolProp name="LoopController.continue_forever">false</boolProp><stringProp name="LoopController.loops">100</stringProp></LoopController><hashTree>'
        .sampler($case, '/stocks', 'GET', $arguments).'<hashTree>'.assertion('Validate every measured listing', $validation).'</hashTree>'
        .'</hashTree></hashTree></hashTree></hashTree></jmeterTestPlan>';
    $doc = new DOMDocument();
    $doc->preserveWhiteSpace = false;
    $doc->formatOutput = true;
    if (!$doc->loadXML($plan)) throw new RuntimeException('Invalid generated XML');
    $doc->save(__DIR__.'/'.$case.'.jmx');
    echo 'Generated '.$case.'.jmx: 100 measured requests, authenticated cookies, CSRF extraction, row assertions.'.PHP_EOL;
}

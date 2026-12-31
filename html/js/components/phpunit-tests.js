/**
 * PHPUnit Tests Component
 * Handles test management interface including running tests, viewing results,
 * test statistics, and individual test file management
 */
mb.registerComponent('phpunit-tests', function($element, componentData) {
    console.log('Initializing phpunit-tests component', $element);
    
    // Test management state
    let testResults = {};
    let runningTests = new Set();
    
    // DOM elements
    const globalOutput = document.getElementById('test-output-global');
    const passedCount = document.getElementById('passed-count');
    const failedCount = document.getElementById('failed-count');
    const runningCount = document.getElementById('running-count');
    
    // Initialize Materialize components
    if (typeof M !== 'undefined') {
        M.AutoInit();
    }
    
    // Setup all event handlers
    setupMainControls();
    setupIndividualTestButtons();
    setupPredeployCheck();
    updateStats();
    
    function apiFetch(url, options = {}) {
        return fetch(url, {
            ...options,
            headers: { 'Authorization': 'Bearer ' + mb.csrf_token }
        });
    }
    
    function setText(id, text, ok) {
        const el = document.getElementById(id);
        if (!el) return;
        el.textContent = text;
        el.className = ok ? 'green-text text-darken-2' : 'red-text text-darken-2';
    }
    
    function setupPredeployCheck() {
        const button = document.getElementById('run-predeploy');
        if (!button) return;
        button.addEventListener('click', () => runPredeployChecks(button));
        loadDeployStatus();
    }
    
    async function loadDeployStatus() {
        try {
            const response = await apiFetch('/?api=admin&action=migration_status');
            const result = await response.json();
            if (!result.success) throw new Error(result.error || 'Status unavailable');
            
            setText('predeploy-database', `Connected to ${result.database.database} (${result.database.environment})`, true);
            
            const problems = [];
            Object.entries(result.apps).forEach(([app, status]) => {
                const pending = status.migrations.filter(m => !m.applied).length;
                const changed = status.migrations.filter(m => m.checksum_matches === false).length;
                if (pending) problems.push(`${app}: ${pending} pending`);
                if (changed) problems.push(`${app}: ${changed} changed since applied`);
            });
            setText('predeploy-migrations', problems.join(', ') || 'None', problems.length === 0);
        } catch (error) {
            setText('predeploy-database', `Could not check: ${error.message}`, false);
            setText('predeploy-migrations', 'Unknown', false);
        }
    }
    
    // One PHPUnit process per file, so a crash in one check cannot hide the others
    async function runPredeployChecks(button) {
        const items = Array.from(document.querySelectorAll('.predeploy-item'));
        const verdict = document.getElementById('predeploy-verdict');
        let failed = 0;
        button.disabled = true;
        
        items.forEach(item => {
            item.querySelector('.predeploy-result').textContent = 'Waiting';
            item.querySelector('.predeploy-result').className = 'secondary-content grey-text predeploy-result';
            item.querySelector('.test-output').style.display = 'none';
        });
        
        for (const [index, item] of items.entries()) {
            const status = item.querySelector('.predeploy-result');
            const output = item.querySelector('.test-output');
            status.textContent = 'Running';
            verdict.textContent = `Running ${index + 1} of ${items.length}...`;
            verdict.className = 'blue-text';
            
            let result;
            try {
                const formData = new FormData();
                formData.append('action', 'phpunit_run_single_test');
                formData.append('test_file', item.dataset.testFile);
                const response = await apiFetch('/?api=admin', { method: 'POST', body: formData });
                result = await response.json();
            } catch (error) {
                result = { success: false, output: error.message };
            }
            
            const passed = result.success && !result.nothing_verified;
            if (!passed) {
                failed++;
                output.textContent = result.output || result.error || 'No output';
                output.style.display = 'block';
            }
            status.textContent = passed
                ? (result.skipped ? `Passed (${result.skipped} skipped)` : 'Passed')
                : (result.success ? 'Not verified (skipped)' : 'Failed');
            status.className = `secondary-content predeploy-result ${passed ? 'green-text text-darken-2' : 'red-text text-darken-2'}`;
        }
        
        verdict.textContent = failed
            ? `${failed} of ${items.length} checks need attention`
            : `All ${items.length} checks passed`;
        verdict.className = failed ? 'red-text text-darken-2' : 'green-text text-darken-2';
        button.disabled = false;
    }
    
    function setupMainControls() {
        // Event listeners for main controls
        const runTestsBtn = document.getElementById('run-tests');
        const runAllTestsBtn = document.getElementById('run-all-tests');
        const runUnitTestsBtn = document.getElementById('run-unit-tests');
        const runIntegrationTestsBtn = document.getElementById('run-integration-tests');
        
        if (runTestsBtn) {
            runTestsBtn.addEventListener('click', () => {
                const suite = document.getElementById('test-suite').value;
                const testFilter = document.getElementById('test-filter').value;
                const coverage = document.getElementById('coverage-enabled').checked;
                runPHPUnit(suite, testFilter, coverage);
            });
        }
        
        if (runAllTestsBtn) {
            runAllTestsBtn.addEventListener('click', () => {
                runPHPUnit('all', '', false);
            });
        }
        
        if (runUnitTestsBtn) {
            runUnitTestsBtn.addEventListener('click', () => {
                runPHPUnit('Unit', '', false);
            });
        }
        
        if (runIntegrationTestsBtn) {
            runIntegrationTestsBtn.addEventListener('click', () => {
                runPHPUnit('Integration', '', false);
            });
        }
    }
    
    function setupIndividualTestButtons() {
        // Event listeners for individual test files
        document.querySelectorAll('.run-single-test').forEach(button => {
            button.addEventListener('click', (e) => {
                const testItem = e.target.closest('.test-file-item');
                const testFile = testItem.dataset.testFile;
                runSingleTest(testFile);
            });
        });
        
        document.querySelectorAll('.view-test-code').forEach(button => {
            button.addEventListener('click', (e) => {
                const testItem = e.target.closest('.test-file-item');
                const testFile = testItem.dataset.testFile;
                viewTestCode(testFile);
            });
        });
    }
    
    // Main PHPUnit runner
    async function runPHPUnit(suite = 'all', testFilter = '', coverage = false) {
        try {
            globalOutput.textContent = 'Running PHPUnit tests...';
            globalOutput.className = 'test-output-global';
            
            const formData = new FormData();
            formData.append('action', 'phpunit_run_tests');
            formData.append('suite', suite);
            formData.append('test_filter', testFilter);
            formData.append('coverage', coverage);
            
            const response = await apiFetch('/?api=admin', {
                method: 'POST',
                body: formData
            });
            
            const result = await response.json();
            testResults[`phpunit-${suite}`] = result;
            
            // Update global output
            globalOutput.textContent = result.output;
            
            if (result.success) {
                globalOutput.className = 'test-output-global success';
                if (typeof M !== 'undefined') {
                    M.toast({html: `PHPUnit tests completed successfully!`, classes: 'green'});
                }
            } else {
                globalOutput.className = 'test-output-global error';
                if (typeof M !== 'undefined') {
                    M.toast({html: `PHPUnit tests failed. Check output for details.`, classes: 'red'});
                }
            }
            
            updateStats();
        } catch (error) {
            globalOutput.textContent = `Error running tests: ${error.message}`;
            globalOutput.className = 'test-output-global error';
            if (typeof M !== 'undefined') {
                M.toast({html: `Error: ${error.message}`, classes: 'red'});
            }
        }
    }
    
    // Individual test runner
    async function runSingleTest(testFile) {
        try {
            const testItem = document.querySelector(`.test-file-item[data-test-file="${testFile}"]`);
            const statusEl = testItem.querySelector('.test-status');
            const resultsEl = testItem.querySelector('.test-results');
            
            // Update status
            statusEl.textContent = 'Running';
            statusEl.className = 'badge blue test-status';
            statusEl.dataset.status = 'running';
            testItem.classList.add('running');
            runningTests.add(testFile);
            updateStats();
            
            const formData = new FormData();
            formData.append('action', 'phpunit_run_single_test');
            formData.append('test_file', testFile);
            
            const response = await apiFetch('/?api=admin', {
                method: 'POST',
                body: formData
            });
            
            const result = await response.json();
            testResults[testFile] = result;
            
            // Update status and show results
            if (result.success) {
                statusEl.textContent = 'Passed';
                statusEl.className = 'badge green success test-status';
                resultsEl.querySelector('.test-output').className = 'test-output success';
            } else {
                statusEl.textContent = 'Failed';
                statusEl.className = 'badge red error test-status';
                resultsEl.querySelector('.test-output').className = 'test-output error';
            }
            
            statusEl.dataset.status = result.success ? 'passed' : 'failed';
            resultsEl.querySelector('.test-output').textContent = result.output;
            resultsEl.style.display = 'block';
            testItem.classList.remove('running');
            runningTests.delete(testFile);
            updateStats();
        } catch (error) {
            console.error('Error running test:', error);
            runningTests.delete(testFile);
            updateStats();
        }
    }
    
    async function viewTestCode(testFile) {
        try {
            const response = await apiFetch(`/?api=admin&action=phpunit_get_test_content&test_file=${encodeURIComponent(testFile)}`);
            const result = await response.json();
            
            if (result.error) {
                if (typeof M !== 'undefined') {
                    M.toast({html: `Error: ${result.error}`, classes: 'red'});
                }
                return;
            }
            
            document.getElementById('modal-test-filename').textContent = result.file;
            document.getElementById('metadata-content').textContent = `${result.size} bytes | Modified: ${result.modified}`;
            document.getElementById('test-code-content').textContent = result.content;
            
            if (typeof M !== 'undefined') {
                M.Modal.getInstance(document.getElementById('test-code-modal')).open();
            }
        } catch (error) {
            if (typeof M !== 'undefined') {
                M.toast({html: `Error loading test code: ${error.message}`, classes: 'red'});
            }
        }
    }
    
    function updateStats() {
        let passed = 0, failed = 0, running = runningTests.size;
        
        Object.values(testResults).forEach(result => {
            if (result && result.success !== undefined) {
                if (result.success) passed++; else failed++;
            }
        });
        
        if (passedCount) passedCount.textContent = `${passed} Passed`;
        if (failedCount) failedCount.textContent = `${failed} Failed`;
        if (runningCount) runningCount.textContent = `${running} Running`;
    }
}, ['jQuery']);
<?php
declare(strict_types=1);
/**
 * Owner Console > Developer guide. Tab "guide": how the software is built and released. Tab "updates": config/changelog.php.
 * Keep this page in plain words: it is read by the owner and by any future developer.
 * @var string $tab @var list<array> $changelog
 */
$steps = static function (array $items): string {
    $out = '<ol class="dg-steps">';
    foreach ($items as [$title, $text]) {
        $out .= '<li><b>' . e($title) . '</b><span>' . $text . '</span></li>';
    }
    return $out . '</ol>';
};
?>
<style nonce="<?= e($cspNonce) ?>">
.dg{max-width:820px}
.dg h2{margin:2.25rem 0 .6rem;padding-top:1.25rem;border-top:1px solid rgb(var(--line));font-family:var(--font-display,inherit);font-size:1.3rem;font-weight:600;color:rgb(var(--ink))}
.dg h3{margin:1.4rem 0 .35rem;font-size:1.02rem;font-weight:600;color:rgb(var(--ink))}
.dg p{margin:.5rem 0;color:rgb(var(--ink));line-height:1.7;font-size:.95rem}
.dg .dg-muted{color:rgb(var(--muted))}
.dg code{font-size:.84em;background:rgb(var(--soft));border:1px solid rgb(var(--line));padding:.05em .35em;border-radius:6px}
.dg pre{overflow-x:auto;background:rgb(var(--soft));border:1px solid rgb(var(--line));border-radius:12px;padding:.85rem 1rem;font-size:.82rem;line-height:1.55}
.dg-steps{display:grid;gap:.5rem;margin:1rem 0;padding:0;list-style:none;counter-reset:s}
.dg-steps li{display:grid;grid-template-columns:2rem minmax(0,1fr);gap:.2rem .8rem;border:1px solid rgb(var(--line));border-radius:14px;background:rgb(var(--card));padding:.75rem 1rem}
.dg-steps li::before{counter-increment:s;content:counter(s);grid-row:span 2;display:grid;place-items:center;width:2rem;height:2rem;border-radius:50%;background:rgb(var(--brand));color:#fff;font-weight:700;font-size:.85rem}
.dg-steps b{color:rgb(var(--ink));font-size:.95rem}
.dg-steps span{color:rgb(var(--muted));font-size:.9rem;line-height:1.6}
.dg-table{overflow-x:auto;border:1px solid rgb(var(--line));border-radius:14px;background:rgb(var(--card));margin:1rem 0}
.dg-table table{width:100%;border-collapse:collapse;font-size:.88rem}
.dg-table th,.dg-table td{text-align:left;vertical-align:top;padding:.6rem .85rem;border-bottom:1px solid rgb(var(--line));color:rgb(var(--ink))}
.dg-table th{font-size:.72rem;letter-spacing:.06em;text-transform:uppercase;color:rgb(var(--muted));background:rgb(var(--soft))}
.dg-table tr:last-child td{border-bottom:0}
.dg-note{margin:1rem 0;border-left:4px solid rgb(var(--brand));background:rgb(var(--soft));border-radius:0 12px 12px 0;padding:.8rem 1rem;font-size:.92rem;color:rgb(var(--ink))}
.dg-note.is-warn{border-left-color:rgb(var(--gold))}
.dg-two{display:grid;gap:1rem;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));margin:1rem 0}
.dg-box{border:1px solid rgb(var(--line));border-radius:14px;background:rgb(var(--card));padding:1rem 1.1rem}
.dg-box h3{margin-top:0}
.dg-list{margin:.4rem 0;padding-left:1.2rem;display:grid;gap:.3rem;font-size:.92rem;color:rgb(var(--ink))}
.dg-toc{display:flex;flex-wrap:wrap;gap:.4rem;margin:1rem 0 0}
.dg-toc a{border:1px solid rgb(var(--line));border-radius:99px;padding:.3rem .75rem;font-size:.8rem;color:rgb(var(--ink));text-decoration:none}
.dg-toc a:hover{border-color:rgb(var(--brand));color:rgb(var(--brand))}
.dg-rel{border:1px solid rgb(var(--line));border-radius:16px;background:rgb(var(--card));padding:1.1rem 1.2rem;margin:0 0 1rem}
.dg-rel-head{display:flex;flex-wrap:wrap;align-items:baseline;justify-content:space-between;gap:.5rem}
.dg .dg-rel-head h2{all:unset;font-weight:600;font-size:1.05rem;color:rgb(var(--ink))}
.dg-rel-date{font-size:.8rem;color:rgb(var(--muted));font-variant-numeric:tabular-nums}
.dg-chips{display:flex;flex-wrap:wrap;gap:.35rem;margin:.6rem 0}
.dg-chip{font-size:.72rem;border-radius:99px;padding:.15rem .55rem;background:rgb(var(--soft));border:1px solid rgb(var(--line));color:rgb(var(--muted))}
.dg-chip.is-db{background:rgb(var(--gold)/.12);border-color:rgb(var(--gold)/.4);color:rgb(var(--ink))}
.dg .dg-files{margin:.5rem 0 0;font-size:.78rem;color:rgb(var(--muted));word-break:break-all}
</style>

<div class="bl-head">
    <div><p class="eyebrow">Platform</p><h1 class="font-display text-[26px] font-semibold text-ink sm:text-[30px]">Developer guide</h1>
        <p class="mt-1 text-sm text-muted">How Aremu CBT is built and released, and every update that reached this site.</p></div>
</div>

<nav class="re-tabs mt-6" aria-label="Developer guide">
    <a href="<?= e(url('/console/guide')) ?>" <?= $tab === 'guide' ? 'aria-current="page"' : '' ?>><?= icon('file-text', 'h-4 w-4') ?>How it works</a>
    <a href="<?= e(url('/console/guide?tab=updates')) ?>" <?= $tab === 'updates' ? 'aria-current="page"' : '' ?>><?= icon('list-checks', 'h-4 w-4') ?>Updates log</a>
</nav>

<div class="dg mt-6">
<?php if ($tab === 'updates'): ?>
    <p class="dg-muted">Newest first. Each release lists what changed, its Git commits (on GitHub, branch <code>cbt-school-workflow</code>), any database update, and the main files. The list lives in <code>config/changelog.php</code>; add an entry with every release.</p>
    <?php foreach ($changelog as $rel): ?>
        <article class="dg-rel">
            <div class="dg-rel-head"><h2><?= e($rel['title']) ?></h2><span class="dg-rel-date"><?= e(date('j M Y', strtotime($rel['date']))) ?></span></div>
            <div class="dg-chips">
                <?php foreach ($rel['commits'] as $c): ?><span class="dg-chip">commit <?= e($c) ?></span><?php endforeach; ?>
                <?php if (!empty($rel['migration'])): ?><span class="dg-chip is-db">database update <?= e($rel['migration']) ?></span><?php endif; ?>
            </div>
            <ul class="dg-list"><?php foreach ($rel['changes'] as $c): ?><li><?= e($c) ?></li><?php endforeach; ?></ul>
            <?php if (!empty($rel['files'])): ?><p class="dg-files">Main files: <?= e(implode(' · ', $rel['files'])) ?></p><?php endif; ?>
        </article>
    <?php endforeach; ?>
<?php else: ?>
    <div class="dg-toc">
        <a href="#dg-flow">How a page is made</a><a href="#dg-folders">Where things live</a><a href="#dg-example">One feature</a><a href="#dg-migrations">Migrations</a>
        <a href="#dg-release">Safe release</a><a href="#dg-rules">Rules</a><a href="#dg-errors">Finding errors</a><a href="#dg-editing">Editing safely</a><a href="#dg-words">Words</a>
    </div>

    <h2 id="dg-flow">1. How a page is made</h2>
    <p>Every page opened or button pressed runs the same chain on the server. Like a school office: the gate man checks who you are, the receptionist sends you to the right desk, the officer does the work with the files cabinet, and the secretary types the letter you take away.</p>
    <?= $steps([
        ['Router', 'Reads the address (for example <code>/school/billing</code>) and finds the controller method for it. Public pages: <code>routes/web.php</code>. Signed-in pages: <code>routes/portal.php</code>.'],
        ['Middleware (the gate)', 'Checks before the page: signed in? school active or paused? form security token (CSRF) correct? too many requests? Folder: <code>app/Middleware</code>.'],
        ['Controller (the officer)', 'Takes the request, asks services for what it needs, chooses the view. Kept short. Folder: <code>app/Controllers</code>.'],
        ['Services and models (the real work)', 'Services hold business rules (marking, billing, reminders, cheating alerts). Models read and write one kind of database record. Folders: <code>app/Services</code>, <code>app/Models</code>.'],
        ['View (the letter)', 'A PHP template that turns data into HTML, inside a layout (header, menu, footer). Folder: <code>resources/views</code>.'],
        ['The browser finishes it', 'Styles (CSS) and small scripts (JS) from <code>public/assets</code> make it look right and react to taps.'],
    ]) ?>

    <h2 id="dg-folders">2. Where everything lives</h2>
    <div class="dg-table"><table>
        <thead><tr><th>Folder</th><th>What is inside</th><th>Change it when…</th></tr></thead>
        <tbody>
        <tr><td><code>routes/</code></td><td>Every address and who handles it</td><td>you add a page or button action</td></tr>
        <tr><td><code>app/Controllers/</code></td><td>One file per area (exams, billing, results…)</td><td>a page needs other data or a new action</td></tr>
        <tr><td><code>app/Services/</code></td><td>Business rules</td><td>a rule changes (price, grace days, warning count)</td></tr>
        <tr><td><code>app/Models/</code></td><td>Reading and saving database records</td><td>a new field must be saved or listed</td></tr>
        <tr><td><code>app/Middleware/</code></td><td>Sign-in, school status, security checks</td><td>rarely; very carefully</td></tr>
        <tr><td><code>app/Core/</code></td><td>The engine: router, database, sessions, views</td><td>almost never</td></tr>
        <tr><td><code>resources/views/</code></td><td>The pages people see</td><td>wording or layout changes</td></tr>
        <tr><td><code>resources/css/portal.css</code></td><td>Style source (built into <code>public/assets/css</code>)</td><td>colours or spacing change, then rebuild</td></tr>
        <tr><td><code>public/assets/</code></td><td>Built CSS, scripts, images, icons, fonts</td><td>a script or image changes</td></tr>
        <tr><td><code>database/migrations/</code></td><td>Numbered files that change the database</td><td>a new table or column is needed</td></tr>
        <tr><td><code>config/</code></td><td>Settings, menus, this updates log</td><td>a menu or setting changes; every release</td></tr>
        <tr><td><code>storage/</code></td><td>Logs, uploads, receipts, cache (not in Git)</td><td>never by hand; read the logs</td></tr>
        <tr><td><code>tests/</code></td><td>Automatic checks</td><td>with every new feature</td></tr>
        <tr><td><code>.env</code></td><td>Secrets: database password, app key, API keys</td><td>only on the server; never share or commit</td></tr>
        </tbody>
    </table></div>

    <h2 id="dg-example">3. One feature, start to end</h2>
    <p>The print-shop link a teacher sends on WhatsApp:</p>
    <?= $steps([
        ['The teacher opens the paper exam page', '<code>routes/portal.php</code> sends <code>/school/exams/{id}/paper</code> to <code>PaperController::hub</code>, which calls <code>PrintLink::make()</code> and passes the links to <code>resources/views/school/paper/hub.php</code>.'],
        ['The print shop opens the link', '<code>routes/web.php</code> sends <code>/print/{token}</code> to <code>PrintLinkController::show</code>. No sign-in.'],
        ['The link is checked', '<code>app/Services/PrintLink.php</code> confirms the secret signature and the 7 days. Change one letter and it is refused.'],
        ['The paper is built', '<code>PaperService</code> loads questions and the class list; <code>school/paper/print.php</code> lays them out for A4.'],
        ['A test proves it', '<code>tests/Unit/PrintLinkTest.php</code> runs before every release.'],
    ]) ?>

    <h2 id="dg-migrations">4. Migrations explained</h2>
    <p>The database is a set of tables, like exercise books with ruled columns. When a feature needs a new book or column, nobody edits the live database by hand. We write a <b>migration</b>: a numbered file that says exactly what to add, for example <code>database/migrations/2026_12_01_000035_billing_payments.php</code>. It only creates what is missing, so running it twice is harmless.</p>
    <p>On a computer: <code>php cbt migrate</code>. On the live site: <b>System → Apply database updates</b>. Only new numbers run.</p>
    <div class="dg-note is-warn"><b>Order that never breaks the site:</b> upload the migration file, press Apply database updates, then upload the code that uses it. The code is also written to cope if the table is not there yet.</div>
    <ul class="dg-list">
        <li>Migrations only add. Never delete a column or table in the same release that stops using it.</li>
        <li>Back up the database first (System → backup, or <code>php cbt db:backup</code>).</li>
        <li>Never edit a migration that already ran live; write a new one with the next number.</li>
    </ul>

    <h2 id="dg-release">5. The safe release routine</h2>
    <?= $steps([
        ['Build and try it locally', 'XAMPP runs a full copy at <code>http://localhost/CBT-EXAMINATION</code> with its own database. Nothing live is touched.'],
        ['Run the checks', '<code>php -l file.php</code> catches typing mistakes; <code>php vendor/bin/phpunit</code> runs every test. All must pass.'],
        ['Commit and push to GitHub', 'A clear message per change. Any old version can be brought back.'],
        ['Write the updates log', 'Add the release to <code>config/changelog.php</code> so it shows on this page.'],
        ['List only the changed files', '<code>git diff --name-only &lt;last-live-commit&gt; HEAD</code>.'],
        ['Back up the live files', 'Every live file about to be replaced is downloaded first into <code>C:\xampp\htdocs\cbt-live-backup-&lt;date-time&gt;</code>.'],
        ['Upload and verify', 'Each file is uploaded by FTP, then compared byte for byte. (Images can show FAILED because the host re-compresses them; they still work.)'],
        ['Database updates, if any', 'Press Apply database updates on the System page.'],
        ['Check the live site', 'Open the changed pages on a phone. If wrong, copy the backed-up files back.'],
    ]) ?>

    <h2 id="dg-rules">6. Rules that keep it alive for years</h2>
    <div class="dg-two">
        <div class="dg-box"><h3>Always</h3><ul class="dg-list">
            <li>Change and test locally first</li><li>Back up live files and the database before an update</li><li>Release small pieces, often</li>
            <li>Add a test for rules about money, marks and access</li><li>Read the error log the day after a release</li><li>Keep <code>.env</code>, FTP and bank details private</li></ul></div>
        <div class="dg-box"><h3>Never</h3><ul class="dg-list">
            <li>Edit files directly on the live server</li><li>Delete database columns or tables in a hurry</li><li>Release while schools are writing exams</li>
            <li>Put passwords or keys in code, chat or GitHub</li><li>Upload a file nobody has opened and checked</li><li>Ignore a failing test "just this once"</li></ul></div>
    </div>

    <h2 id="dg-errors">7. Finding hidden errors</h2>
    <div class="dg-table"><table>
        <thead><tr><th>Where</th><th>What it tells you</th></tr></thead>
        <tbody>
        <tr><td><code>storage/logs/</code></td><td>One line per problem: time, level, message, file and line, and the address. Download by FTP and search for <code>"level":"error"</code>.</td></tr>
        <tr><td>Browser console (F12 → Console)</td><td>Script problems, such as a button that does nothing, and files that failed to load.</td></tr>
        <tr><td><code>php -l path/file.php</code></td><td>A missing bracket or semicolon, before uploading.</td></tr>
        <tr><td><code>php vendor/bin/phpunit</code></td><td>Which feature broke while changing another.</td></tr>
        <tr><td>System page</td><td>Health checks, pending database updates, failed background jobs.</td></tr>
        </tbody>
    </table></div>
    <div class="dg-note">Once a week, download the newest log and look for <code>error</code> lines. The same error repeating is a real bug.</div>

    <h2 id="dg-editing">8. Editing code safely</h2>
    <h3>Without AI</h3>
    <?= $steps([
        ['Find the page', 'Search the address in <code>routes/</code>; it names the controller. The controller’s <code>page(...)</code> or <code>render(...)</code> line names the view file.'],
        ['Make one small change', 'Wording and layout: the view. Rules: the service. One thing at a time.'],
        ['Check it', '<code>php -l</code> the file, open it on localhost, run the tests.'],
        ['Review', '<code>git diff</code> shows every changed line. Undo a file with <code>git checkout -- path/file</code>.'],
        ['Commit, log, release', 'Follow section 5.'],
    ]) ?>
<pre>git status
git diff
php -l app/Services/BillingService.php
php vendor/bin/phpunit --filter Billing
git add app/Services/BillingService.php
git commit -m "Billing: grace period is now 10 days"
git push</pre>
    <h3>With AI</h3>
    <ul class="dg-list">
        <li>Ask it to explain the file first and to name the files it will touch.</li>
        <li>Ask for a small change and the diff, not a whole new file.</li>
        <li>Ask it to run <code>php -l</code> and the tests and show the result.</li>
        <li>Never paste passwords, <code>.env</code> or bank details into an AI chat.</li>
        <li>Release with the same routine and add the updates log entry.</li>
    </ul>

    <h2 id="dg-words">9. Words to know</h2>
    <div class="dg-table"><table><tbody>
        <tr><td><b>Route</b></td><td>An address the site answers, linked to a controller method.</td></tr>
        <tr><td><b>Controller</b></td><td>Receives a request and decides what page or data to return.</td></tr>
        <tr><td><b>Service</b></td><td>Holds a business rule used by many controllers.</td></tr>
        <tr><td><b>Model</b></td><td>Reads and writes one kind of database record.</td></tr>
        <tr><td><b>View / layout</b></td><td>The template of a page / the frame around many pages.</td></tr>
        <tr><td><b>Middleware</b></td><td>Checks that run before any page.</td></tr>
        <tr><td><b>Migration</b></td><td>A numbered file that adds tables or columns.</td></tr>
        <tr><td><b>Session</b></td><td>How the site remembers someone is signed in, until the time the owner set.</td></tr>
        <tr><td><b>CSRF token</b></td><td>A hidden code in each form that stops other websites submitting it.</td></tr>
        <tr><td><b>Commit / push</b></td><td>Save a named snapshot of the code / send it to GitHub.</td></tr>
        <tr><td><b>Deploy</b></td><td>Copy changed files to the live server.</td></tr>
        <tr><td><b>PWA</b></td><td>The website installed on a phone like an app.</td></tr>
        <tr><td><b>Test</b></td><td>A small program that checks a feature still gives the right answer.</td></tr>
    </tbody></table></div>
<?php endif; ?>
</div>

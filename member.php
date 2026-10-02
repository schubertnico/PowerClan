<?php

declare(strict_types=1);

/**
 * PowerClan - PHP/MySQL Clan Portal
 * Member Page
 *
 * @copyright 2001-2026 PowerScripts
 * @license   MIT License
 * @link      https://github.com/schubertnico/PowerClan.git
 */

/** @var mysqli $conn */
/** @var array<string, mixed> $settings */

// Kopf einbinden, bevor irgendetwas ausgegeben wird: header.inc.php setzt
// je nach Lage einen Statuscode (z. B. 503 vor der Installation).
include __DIR__ . '/header.inc.php';

?>
<!--MAIN PAGE-->

<?php
$pcpage = $_GET['pcpage'] ?? '';
$memberid = $_GET['memberid'] ?? '';
$noInfo = '<span class="text-body-secondary">Keine Angabe</span>';

switch ($pcpage) {
    default:
        $result = db_query($conn, 'SELECT id, nick, work FROM pc_members ORDER BY nick');
        $num = mysqli_num_rows($result);
        ?>
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-body-secondary fw-semibold">
                <h1 class="h5 mb-0">Mitglieder</h1>
            </div>
            <?php if ($num === 0): ?>
                <div class="card-body">
                    <div class="alert alert-info mb-0" role="alert">
                        Es sind keine Mitglieder vorhanden.
                    </div>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-striped table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col" class="w-50">Nickname</th>
                                <th scope="col">Aufgabe</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php while ($row = mysqli_fetch_array($result, MYSQLI_ASSOC)): ?>
                            <?php
                            $memberId = (int) $row['id'];
                            $nick = e($row['nick'] ?? '');
                            $work = e($row['work'] ?? '');
                            ?>
                            <tr>
                                <td>
                                    <a id="pcMember<?php echo $memberId; ?>" class="fw-semibold text-break" href="member.php?pcpage=showmember&amp;memberid=<?php echo $memberId; ?>">
                                        <?php echo $nick; ?>
                                    </a>
                                </td>
                                <td><?php echo $work !== '' ? $work : '<span class="text-body-secondary">—</span>'; ?></td>
                            </tr>
                        <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
        <?php
        break;

    case 'showmember':
        if (empty($memberid)) {
            default_error('member.php', 'Bitte wähle ein Mitglied aus.');
        } else {
            $stmt = db_prepare($conn, 'SELECT * FROM pc_members WHERE id = ?');
            $memberIdInt = (int) $memberid;
            $stmt->bind_param('i', $memberIdInt);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result === false) {
                throw new RuntimeException('Failed to get result');
            }
            $num = mysqli_num_rows($result);

            if ($num === 1) {
                $row = mysqli_fetch_array($result, MYSQLI_ASSOC);

                $nick = e($row['nick'] ?? '');
                $work = e($row['work'] ?? '');
                $emailRaw = trim((string) ($row['email'] ?? ''));
                $showEmail = ($row['show_email'] ?? 'NO') === 'YES' && validate_email($emailRaw);
                $discordRaw = trim((string) ($row['discord'] ?? ''));
                $homepageRaw = trim((string) ($row['homepage'] ?? ''));
                $realnameRaw = trim((string) ($row['realname'] ?? ''));
                $age = (int) ($row['age'] ?? 0);
                $infoRaw = (string) ($row['info'] ?? '');
                $hardwareRaw = (string) ($row['hardware'] ?? '');
                $picRaw = trim((string) ($row['pic'] ?? ''));

                // Altdaten wie „www.mein-clan.de“ ohne Schema bekommen https://, alles andere
                // ohne http(s) (etwa javascript:) wird nicht angezeigt
                $homepageUrl = $homepageRaw;
                if ($homepageUrl !== '' && !str_contains($homepageUrl, ':') && pc_valid_url('https://' . $homepageUrl)) {
                    $homepageUrl = 'https://' . $homepageUrl;
                }
                if ($homepageUrl !== '' && pc_valid_url($homepageUrl)) {
                    $homepageHtml = '<a class="link-secondary text-break" href="' . e($homepageUrl) . '" target="_blank" rel="noopener noreferrer">'
                        . e($homepageRaw) . '</a>';
                } else {
                    $homepageHtml = '<span class="text-body-secondary">Keine Homepage</span>';
                }

                $realnameHtml = $realnameRaw === '' ? $noInfo : e($realnameRaw);
                $ageHtml = $age > 0 ? $age . ' Jahre' : $noInfo;
                $infosHtml = trim($infoRaw) === '' ? '<span class="text-body-secondary">Keine persönlichen Informationen</span>' : nl2br(e($infoRaw));
                $hardwareHtml = trim($hardwareRaw) === '' ? '<span class="text-body-secondary">Keine Hardwareinformationen</span>' : nl2br(e($hardwareRaw));

                // Lokale Bilder (images/…) öffnen in der Großansicht, externe Bilder direkt
                $picPath = (string) parse_url($picRaw, PHP_URL_PATH);
                if ($picRaw !== '' && str_starts_with($picRaw, 'images/') && !str_contains($picPath, '..')) {
                    $safePic = e($picRaw);
                    $picHtml = '<a id="pcMemberPic" href="showpic.php?path=' . e(str_replace('%2F', '/', rawurlencode($picRaw))) . '">'
                        . '<img src="' . $safePic . '" class="pc-member-pic" alt="Bild von ' . $nick . '">'
                        . '</a>';
                } elseif ($picRaw !== '' && pc_valid_url($picRaw)) {
                    $safePic = e($picRaw);
                    $picHtml = '<a id="pcMemberPic" href="' . $safePic . '" target="_blank" rel="noopener noreferrer">'
                        . '<img src="' . $safePic . '" class="pc-member-pic" alt="Bild von ' . $nick . '" referrerpolicy="no-referrer">'
                        . '</a>';
                } else {
                    $picHtml = '<span class="text-body-secondary">Kein Bild vorhanden</span>';
                }
                ?>
                <div class="card shadow-sm mb-4">
                    <div class="card-header bg-body-secondary d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <h1 class="h4 mb-0 text-break"><?php echo $nick; ?></h1>
                        <a id="pcBackToMembers" class="btn btn-sm btn-outline-secondary" href="member.php">&laquo; Zurück zu den Mitgliedern</a>
                    </div>
                    <div class="card-body">
                        <div class="row g-4">
                            <div class="col-12 col-md-3 text-center">
                                <?php echo $picHtml; ?>
                            </div>
                            <div class="col-12 col-md-9">
                                <dl class="row mb-0">
                                    <?php if ($showEmail): ?>
                                        <dt class="col-sm-4">E-Mail</dt>
                                        <dd class="col-sm-8"><a class="link-secondary text-break" href="mailto:<?php echo e($emailRaw); ?>"><?php echo e($emailRaw); ?></a></dd>
                                    <?php endif; ?>

                                    <dt class="col-sm-4">Aufgabe</dt>
                                    <dd class="col-sm-8"><?php echo $work !== '' ? $work : '<span class="text-body-secondary">—</span>'; ?></dd>

                                    <?php if ($discordRaw !== ''): ?>
                                        <dt class="col-sm-4">Discord</dt>
                                        <dd class="col-sm-8 text-break"><?php echo e($discordRaw); ?></dd>
                                    <?php endif; ?>

                                    <dt class="col-sm-4">Homepage</dt>
                                    <dd class="col-sm-8"><?php echo $homepageHtml; ?></dd>

                                    <dt class="col-sm-4">Echter Name</dt>
                                    <dd class="col-sm-8"><?php echo $realnameHtml; ?></dd>

                                    <dt class="col-sm-4">Alter</dt>
                                    <dd class="col-sm-8"><?php echo $ageHtml; ?></dd>

                                    <dt class="col-sm-4">Persönliche Infos</dt>
                                    <dd class="col-sm-8 text-break"><?php echo $infosHtml; ?></dd>

                                    <dt class="col-sm-4">Hardware</dt>
                                    <dd class="col-sm-8 text-break"><?php echo $hardwareHtml; ?></dd>
                                </dl>
                            </div>
                        </div>
                    </div>
                </div>
                <?php
            } else {
                default_error('member.php', 'Dieses Mitglied gibt es nicht.');
            }
            $stmt->close();
        }
        break;
}
?>

<!--FOOTER FILE-->
<?php include __DIR__ . '/footer.inc.php'; ?>

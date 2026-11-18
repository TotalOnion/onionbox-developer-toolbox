<?php

namespace OnionWordpressDeveloperToolbox\Services;

use OnionWordpressDeveloperToolbox\Models\HeadingModel;
use OnionWordpressDeveloperToolbox\Validators\Headings\HeadingHierarchyValidator as Rules;

/**
 * Renders the heading audit as one self-contained HTML file that can be sent to Platform Managers
 */
class HeadingReportService {
    public const RULE_LABELS = [
        Rules::RULE_MISSING_H1       => 'Missing H1',
        Rules::RULE_H1_OUTSIDE_MAIN  => 'H1 outside main content',
        Rules::RULE_MULTIPLE_H1      => 'Multiple H1s',
        Rules::RULE_FIRST_NOT_H1     => 'First heading is not the H1',
        Rules::RULE_SKIPPED_LEVEL    => 'Skipped heading level',
        Rules::RULE_EMPTY_HEADING    => 'Empty heading',
        Rules::RULE_HIDDEN_HEADING   => 'Hidden heading',
        Rules::RULE_DUPLICATE        => 'Duplicate heading text',
        Rules::RULE_LONG_H1          => 'Overlong H1',
        Rules::RULE_NO_MAIN_LANDMARK => 'No <main> element',
        'http_error'                 => 'Page could not be loaded',
    ];

    /**
     * @param array $report ['project' => string, 'env' => string, 'run_at' => int, 'summary' => array, 'stats' => array, 'pages' => array]
     *                      Each page: ['url', 'post_id', 'post_type', 'title', 'headings' => HeadingModel[], 'issues' => array]
     * @return bool False if the file could not be written
     */
    public function write( string $path, array $report ): bool {
        if ( ! wp_mkdir_p( dirname( $path ) ) ) {
            return false;
        }

        return file_put_contents( $path, $this->render( $report ) ) !== false;
    }

    public function render( array $report ): string {
        $pages = $report['pages'];
        $pages_with_issues = array_filter( $pages, fn( array $page ) => (bool) $page['issues'] );
        usort( $pages_with_issues, fn( array $a, array $b ) => $this->worst_rank( $b ) <=> $this->worst_rank( $a ) );

        $rule_counts = [];
        foreach ( $pages as $page ) {
            foreach ( $page['issues'] as $issue ) {
                $rule_counts[ $issue['rule'] ] = ( $rule_counts[ $issue['rule'] ] ?? 0 ) + 1;
            }
        }
        arsort( $rule_counts );

        ob_start();
        ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Heading hierarchy audit: <?php echo esc_html( $report['project'] ); ?></title>
<style>
body { font: 15px/1.5 -apple-system, "Segoe UI", Helvetica, Arial, sans-serif; color: #1d2327; max-width: 1000px; margin: 2rem auto; padding: 0 1rem; }
h1 { margin-bottom: 0; }
.meta { color: #50575e; margin-top: .25rem; }
.cards { display: flex; gap: 1rem; flex-wrap: wrap; margin: 1.5rem 0; }
.card { border: 1px solid #c3c4c7; border-radius: 6px; padding: .75rem 1.25rem; min-width: 130px; }
.card strong { display: block; font-size: 1.8rem; }
.bad strong, .sev-bad { color: #b32d2e; }
.warning strong, .sev-warning { color: #996800; }
table { border-collapse: collapse; width: 100%; margin-bottom: 2rem; }
th, td { text-align: left; border-bottom: 1px solid #dcdcde; padding: .4rem .6rem; vertical-align: top; }
.page { border: 1px solid #c3c4c7; border-radius: 6px; padding: 1rem; margin-bottom: 1rem; }
.page h3 { margin: 0 0 .25rem; word-break: break-all; }
.issues { margin: .5rem 0; padding-left: 1.2rem; }
.outline { list-style: none; margin: .5rem 0 0; padding: 0; font-family: ui-monospace, Menlo, monospace; font-size: 13px; }
.outline li { padding: 1px 0; }
.tag { display: inline-block; min-width: 2rem; font-weight: bold; }
.flagged { background: #fcf0f1; }
.ignored { color: #8c8f94; }
</style>
</head>
<body>
<h1>Heading hierarchy audit</h1>
<p class="meta">
    <?php echo esc_html( $report['project'] ); ?> &middot; <?php echo esc_html( $report['env'] ); ?> &middot; <?php echo esc_html( gmdate( 'j M Y H:i', $report['run_at'] ) ); ?> UTC
</p>

<div class="cards">
    <div class="card"><strong><?php echo (int) $report['summary']['pages_checked']; ?></strong>Pages checked</div>
    <div class="card"><strong><?php echo count( $pages_with_issues ); ?></strong>Pages with issues</div>
    <div class="card bad"><strong><?php echo (int) $report['stats']['bad']; ?></strong>Bad</div>
    <div class="card warning"><strong><?php echo (int) $report['stats']['warning']; ?></strong>Warnings</div>
</div>

<h2>Issues by type</h2>
<?php if ( ! $rule_counts ) : ?>
<p>No issues found.</p>
<?php else : ?>
<table>
    <tr><th>Issue</th><th>Severity</th><th>Count</th></tr>
    <?php foreach ( $rule_counts as $rule => $count ) : $severity = Rules::RULE_SEVERITIES[ $rule ] ?? Rules::SEVERITY_BAD; ?>
    <tr>
        <td><?php echo esc_html( self::RULE_LABELS[ $rule ] ?? $rule ); ?></td>
        <td class="sev-<?php echo esc_attr( $severity ); ?>"><?php echo esc_html( $severity ); ?></td>
        <td><?php echo (int) $count; ?></td>
    </tr>
    <?php endforeach; ?>
</table>
<?php endif; ?>

<?php if ( $pages_with_issues ) : ?>
<h2>Pages with issues</h2>
    <?php foreach ( $pages_with_issues as $page ) : $flagged = array_filter( array_column( $page['issues'], 'heading_index' ), fn( $i ) => $i !== null ); ?>
<div class="page">
    <h3><a href="<?php echo esc_url( $page['url'] ); ?>"><?php echo esc_html( $page['url'] ); ?></a></h3>
    <div class="meta"><?php echo esc_html( sprintf( '%s #%d: %s', $page['post_type'], $page['post_id'], $page['title'] ) ); ?></div>
    <ul class="issues">
        <?php foreach ( $page['issues'] as $issue ) : ?>
        <li><span class="sev-<?php echo esc_attr( $issue['severity'] ); ?>"><?php echo esc_html( strtoupper( $issue['severity'] ) ); ?></span>
            <?php echo esc_html( self::RULE_LABELS[ $issue['rule'] ] ?? $issue['rule'] ); ?>: <?php echo esc_html( $issue['message'] ); ?></li>
        <?php endforeach; ?>
    </ul>
        <?php if ( $page['headings'] ) : ?>
    <ul class="outline">
            <?php foreach ( $page['headings'] as $heading ) : /** @var HeadingModel $heading */ ?>
        <li class="<?php echo in_array( $heading->index, $flagged, true ) ? 'flagged ' : ''; ?><?php echo $heading->region !== HeadingModel::REGION_MAIN || $heading->is_hidden ? 'ignored' : ''; ?>" style="margin-left: <?php echo (int) ( ( $heading->level - 1 ) * 20 ); ?>px">
            <span class="tag">H<?php echo (int) $heading->level; ?></span>
            <?php echo esc_html( $heading->text !== '' ? $heading->text : '(empty)' ); ?>
            <?php echo $heading->is_hidden ? '[hidden]' : ( $heading->region !== HeadingModel::REGION_MAIN ? '[' . esc_html( $heading->region ) . ', not checked]' : '' ); ?>
        </li>
            <?php endforeach; ?>
    </ul>
        <?php endif; ?>
</div>
    <?php endforeach; ?>
<?php endif; ?>
</body>
</html>
        <?php
        return (string) ob_get_clean();
    }

    private function worst_rank( array $page ): int {
        $rank = 0;
        foreach ( $page['issues'] as $issue ) {
            $rank = max( $rank, $issue['severity'] === Rules::SEVERITY_BAD ? 2 : 1 );
        }

        return $rank;
    }
}

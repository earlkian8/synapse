<?php

/*
| Writes the text-layer résumé PDFs of the benchmark from resumes/resumes.json.
| The image résumés (scanned, photo, image) are drawn by make_resume_images.py.
|
|     php resources/benchmark/make_resumes.php
|
| Every person, employer, address and contact detail is fictitious.
*/

use Dompdf\Dompdf;

require __DIR__.'/../../vendor/autoload.php';

$dir = __DIR__.'/resumes';
$people = json_decode(file_get_contents($dir.'/resumes.json'), true);
$e = fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');

$jobsHtml = function (array $p) use ($e): string {
    return implode('', array_map(fn (array $j): string => "<p><b>{$e($j[1])}</b>, {$e($j[0])}<br><i>{$e($j[2])} – {$e($j[3])}</i><br>"
        .'Handled day-to-day duties of the role and worked with the team on monthly targets.</p>', $p['jobs']));
};

$education = fn (array $p): array => $p['education'] ?? [[$p['degree'], $p['school'], $p['year']]];

$eduHtml = function (array $p) use ($e, $education): string {
    return implode('', array_map(fn (array $d): string => "<p><b>{$e($d[0])}</b><br>{$e($d[1])}, {$e($d[2])}</p>", $education($p)));
};

$style = '<style>body{font-family:DejaVu Sans,sans-serif;font-size:10.5pt;color:#222} h1{font-size:20pt;margin:0} h2{font-size:12pt;border-bottom:1px solid #999;margin-top:14px} p{margin:4px 0}</style>';

$templates = [
    'one-column' => fn (array $p): string => "<h1>{$e($p['first_name'])} {$e($p['last_name'])}</h1>"
        ."<p>{$e($p['email'])} · {$e($p['phone'])} · Zamboanga City</p>"
        .'<h2>Summary</h2><p>Detail-oriented professional with several years of experience.</p>'
        .'<h2>Experience</h2>'.$jobsHtml($p).'<h2>Education</h2>'.$eduHtml($p)
        .'<h2>Skills</h2><p>Microsoft Excel, reporting, teamwork, time management</p>',

    'two-column' => fn (array $p): string => '<table width="100%" cellpadding="8"><tr>'
        .'<td width="32%" valign="top" style="background:#eef2f7">'
        ."<h1 style=\"font-size:16pt\">{$e($p['first_name'])}<br>{$e($p['last_name'])}</h1>"
        ."<h2>Contact</h2><p>{$e($p['email'])}</p><p>{$e($p['phone'])}</p><p>Zamboanga City</p>"
        .'<h2>Education</h2>'.$eduHtml($p).'<h2>Skills</h2><p>PHP, Laravel, PostgreSQL, Git, REST APIs</p></td>'
        .'<td valign="top"><h2>Profile</h2><p>Developer who enjoys building reliable web services.</p>'
        .'<h2>Work Experience</h2>'.$jobsHtml($p).'</td></tr></table>',

    'taglish' => fn (array $p): string => "<h1>{$e($p['first_name'])} {$e($p['last_name'])}</h1>"
        ."<p>Email: {$e($p['email'])} | Cellphone: {$e($p['phone'])} | Lungsod ng Zamboanga</p>"
        .'<h2>Tungkol sa Akin</h2><p>Masipag at mabilis matuto. Sanay sa troubleshooting ng computers at network, at marunong makipag-usap sa mga user.</p>'
        .'<h2>Karanasan sa Trabaho</h2>'.$jobsHtml($p)
        .'<h2>Edukasyon</h2>'.$eduHtml($p)
        .'<h2>Mga Kasanayan</h2><p>Windows, networking, hardware repair, customer service</p>',

    'references' => fn (array $p): string => "<h1>{$e($p['first_name'])} {$e($p['last_name'])}</h1>"
        ."<p>{$e($p['email'])} · {$e($p['phone'])}</p>"
        .'<h2>Experience</h2>'.$jobsHtml($p).'<h2>Education</h2>'.$eduHtml($p)
        .'<h2>Character References</h2>'
        .implode('', array_map(fn (array $r): string => "<p><b>{$e($r[0])}</b><br>{$e($r[1])}<br>{$e($r[2])} · {$e($r[3])}</p>", $p['references'])),

    'table' => fn (array $p): string => "<h1>{$e($p['first_name'])} {$e($p['last_name'])}</h1>"
        .'<table width="100%" border="1" cellspacing="0" cellpadding="5">'
        ."<tr><th align=\"left\" width=\"28%\">E-mail</th><td>{$e($p['email'])}</td></tr>"
        ."<tr><th align=\"left\">Mobile</th><td>{$e($p['phone'])}</td></tr>"
        .'<tr><th align="left">Address</th><td>Tetuan, Zamboanga City</td></tr></table>'
        .'<h2>Employment History</h2><table width="100%" border="1" cellspacing="0" cellpadding="5"><tr><th>Company</th><th>Position</th><th>From</th><th>To</th></tr>'
        .implode('', array_map(fn (array $j): string => "<tr><td>{$e($j[0])}</td><td>{$e($j[1])}</td><td>{$e($j[2])}</td><td>{$e($j[3])}</td></tr>", $p['jobs']))
        .'</table><h2>Educational Background</h2><table width="100%" border="1" cellspacing="0" cellpadding="5"><tr><th>Degree</th><th>School</th><th>Year</th></tr>'
        ."<tr><td>{$e($p['degree'])}</td><td>{$e($p['school'])}</td><td>{$e($p['year'])}</td></tr></table>",

    'oldest-first' => fn (array $p): string => "<h1>{$e($p['first_name'])} {$e($p['last_name'])}</h1>"
        ."<p>{$e($p['email'])} · {$e($p['phone'])}</p>"
        .'<h2>Education</h2>'.$eduHtml($p)
        .'<h2>Career History (in order)</h2>'.$jobsHtml($p),

    'dense' => fn (array $p): string => "<div style=\"font-size:8.5pt\"><h1 style=\"font-size:15pt\">{$e($p['first_name'])} {$e($p['last_name'])}</h1>"
        .'<h2>Career Objective</h2><p>'.str_repeat('To contribute creative and data-informed content that grows audiences and supports brand goals. ', 4).'</p>'
        .'<h2>Professional Experience</h2>'.$jobsHtml($p)
        .'<h2>Education</h2>'.$eduHtml($p)
        .'<h2>Seminars and Trainings</h2><p>Digital Marketing Fundamentals (2021); Brand Storytelling Workshop (2022); Analytics for Content Teams (2023)</p>'
        .'<h2>Skills</h2><p>Copywriting, SEO, Canva, Google Analytics, project coordination</p>'
        ."<p style=\"margin-top:30px;font-size:7pt;color:#666\">Contact: {$e($p['email'])} | {$e($p['phone'])}</p></div>",
];

foreach ($people as $p) {
    if (! isset($templates[$p['layout']])) {
        continue; // drawn as an image
    }

    $pdf = new Dompdf;
    $pdf->loadHtml('<html><head><meta charset="utf-8">'.$style.'</head><body>'.$templates[$p['layout']]($p).'</body></html>', 'UTF-8');
    $pdf->setPaper('A4');
    $pdf->render();
    file_put_contents($dir.'/'.$p['file'], $pdf->output());
    echo "wrote {$p['file']}\n";
}

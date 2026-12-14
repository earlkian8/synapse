<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * What SYNAPSE is, screen by screen — for the assistant's "how do I…", "where
 * is…", "what can I do here?" (ADR 0059).
 *
 * Each entry is a real screen: where it sits in the sidebar, its address, who
 * may open it (the same permissions the sidebar and the route check), what
 * people do there, and what the assistant can do for it. The guide is always
 * read **for a user**: a screen they cannot open is not described to them, so
 * it never tells anybody about a part of the system they have no access to.
 *
 * It describes the product, not its implementation — no class names, tables or
 * internals — because everything in it may be repeated to whoever asked.
 * Keeping it in step with the sidebar (`lib/app-navigation.ts`) and the routes is
 * part of adding a screen.
 */
final class SystemGuide
{
    /**
     * @var array<string, array{title: string, menu: string, path: string, any: list<string>, about: string, tasks: list<string>, assistant: string, keywords: list<string>}>
     */
    private const SCREENS = [
        'dashboard' => [
            'title' => 'Dashboard', 'menu' => 'Main', 'path' => '/dashboard', 'any' => [],
            'about' => 'The workspace at a glance: headcount, today\'s attendance, leave, hiring, onboarding, offboarding, what needs your attention, and recent activity — only the blocks you have access to.',
            'tasks' => ['See what needs your action today', 'Jump into any module from its card'],
            'assistant' => 'Summarise how the company is doing today, list what needs your attention, and read the recent audit trail.',
            'keywords' => ['home', 'overview', 'today', 'attention', 'summary', 'pulse'],
        ],
        'recruitment' => [
            'title' => 'Recruitment', 'menu' => 'Talent Acquisition', 'path' => '/recruitment', 'any' => ['recruitment.view'],
            'about' => 'Job postings, applicants and each posting\'s hiring board (its pipeline stages), interviews, AI candidate insights, and hiring someone straight into the employee roster. Open postings get a public careers page.',
            'tasks' => ['Create a posting with its pay range, work arrangement and site, and publish it', 'Add applicants and move them through the stages', 'Schedule and record interviews', 'Rank candidates and read AI insights', 'Hire an applicant — they become an employee'],
            'assistant' => 'Everything on this screen: postings, applicants, stage moves, interviews, rankings and hiring.',
            'keywords' => ['hire', 'hiring', 'job', 'posting', 'vacancy', 'applicant', 'candidate', 'interview', 'careers'],
        ],
        'my-interviews' => [
            'title' => 'My interviews', 'menu' => 'Recruitment → My interviews', 'path' => '/recruitment/interviews', 'any' => ['recruitment.interview'],
            'about' => 'The candidate interviews HR has booked you on: when and where, the candidate\'s résumé and answers, and your verdict and feedback. Only your own interviews; postings and the hiring board stay with HR.',
            'tasks' => ['See your upcoming interviews', 'Open a candidate\'s résumé before the interview', 'Record Passed or Not a fit, with feedback'],
            'assistant' => 'Not available yet: record your verdict on this screen.',
            'keywords' => ['my interviews', 'interviewer', 'interview a candidate', 'verdict', 'feedback'],
        ],
        'onboarding' => [
            'title' => 'Onboarding', 'menu' => 'Talent Acquisition', 'path' => '/onboarding', 'any' => ['onboarding.view'],
            'about' => 'A checklist for each new hire, seeded from an onboarding program, with tasks assigned to people and due dates.',
            'tasks' => ['Start onboarding for a new hire', 'Add, assign and complete tasks', 'Nudge whoever owns an overdue task'],
            'assistant' => 'Start and manage onboarding cases and their tasks, and nudge owners.',
            'keywords' => ['new hire', 'orientation', 'checklist', 'first day', 'tasks'],
        ],
        'employees' => [
            'title' => 'Employees', 'menu' => 'Workforce', 'path' => '/employees', 'any' => ['employees.view'],
            'about' => 'The HR hub: every employee\'s 201 file — personal and employment details, position and department, manager, schedule, documents, certifications and promotions.',
            'tasks' => ['Add, edit, archive and restore employees', 'Upload documents and certifications', 'Assign a work schedule', 'Export the list'],
            'assistant' => 'Find, count and read employees, add or update them, archive them, and list or add certifications. Pay, government ID numbers, bank details, home addresses and birth dates are never discussed in chat.',
            'keywords' => ['employee', 'staff', 'people', '201', 'profile', 'record', 'headcount', 'directory', 'certification', 'document'],
        ],
        'employee-access' => [
            'title' => 'App access', 'menu' => 'Workforce → Employees', 'path' => '/employees/access', 'any' => ['employees.invite'],
            'about' => 'Who can sign in as which employee: invitations sent to employees, requests from people who joined with the company code, and the company join code itself.',
            'tasks' => ['Invite an employee to the app', 'Approve or decline a join request, linking it to a roster line', 'Turn joining by code on or off, or generate a new code'],
            'assistant' => 'List invitations and join requests, invite or revoke, approve or decline a request, and switch joining by code on or off or replace the code (it never shows the code itself).',
            'keywords' => ['invite', 'invitation', 'join', 'join code', 'join request', 'app access', 'mobile app', 'sign up'],
        ],
        'attendance' => [
            'title' => 'Attendance', 'menu' => 'Workforce', 'path' => '/attendance', 'any' => ['attendance.view'],
            'about' => 'Daily time records built from clock-ins: worked hours, lateness, undertime, overtime and night differential, judged by each person\'s schedule and the attendance policy. Overtime that needs approval waits for a sign-off.',
            'tasks' => ['Review and correct a day', 'Sign off a day, or every pending one', 'Re-apply the current schedules and policies to a period', 'Export time records'],
            'assistant' => 'Read attendance and exceptions, record punches, set roster entries, sign off days (one or all pending) and re-apply schedules and policies to a period.',
            'keywords' => ['attendance', 'dtr', 'time', 'clock', 'punch', 'late', 'overtime', 'absent', 'undertime', 'sign off', 'approve overtime'],
        ],
        'roster' => [
            'title' => 'Shift Roster', 'menu' => 'Attendance → Shift roster', 'path' => '/attendance/roster', 'any' => ['attendance.roster.view'],
            'about' => 'Who works which schedule, and one-off shift changes for a day.',
            'tasks' => ['Assign schedules to people', 'Override a single day'],
            'assistant' => 'Read shifts and set a one-off roster entry; bulk assignment stays on this screen.',
            'keywords' => ['roster', 'shift', 'assignment', 'override'],
        ],
        'kiosks' => [
            'title' => 'Kiosks', 'menu' => 'Attendance → Kiosks', 'path' => '/attendance/kiosks', 'any' => ['attendance.kiosks.manage'],
            'about' => 'Shared tablets at a site where people without a phone clock in with their employee number and a PIN. Each kiosk is paired with a one-time code and stands at a site; each person is given a PIN they replace with their own the first time.',
            'tasks' => ['Add a kiosk and pair a tablet with a code', 'Give PINs to people without a phone, and print their slips', 'Give a new PIN to someone who forgot theirs or is locked out', 'Sign a lost tablet out'],
            'assistant' => 'List kiosks and who holds a PIN, sign a kiosk\'s device out, and withdraw a PIN. Pairing codes and PINs are only ever shown on this screen.',
            'keywords' => ['kiosk', 'bundy', 'time clock', 'tablet', 'pin', 'no phone', 'shared device', 'pairing code'],
        ],
        'qr-stations' => [
            'title' => 'QR stations', 'menu' => 'Attendance → QR stations', 'path' => '/attendance/qr', 'any' => ['attendance.qr.manage', 'attendance.qr.display'],
            'about' => 'Screens at a site showing a code that changes every few seconds, which people scan to clock in: with the SYNAPSE app, or — where a station allows it — with any phone\'s camera, typing their employee number and kiosk PIN in the browser. A scan is accepted only from a phone inside the station\'s site, with a precise location that isn\'t faked, that hasn\'t clocked in somebody else that day, and on the office network when the station asks for it; every scan, refused ones included, is listed with why.',
            'tasks' => ['Add a station at a site', 'Show its code on a screen', 'Read who scanned, and the refused scans', 'Reset a station\'s codes or switch it off'],
            'assistant' => 'Nothing: QR stations are set up and shown on this screen.',
            'keywords' => ['qr', 'qr code', 'scan', 'station', 'buddy punching', 'fake gps', 'clock in with qr', 'dtr qr', 'without the app', 'employee number', 'office wifi'],
        ],
        'my-attendance' => [
            'title' => 'My attendance', 'menu' => 'Attendance (also the mobile app)', 'path' => '/attendance/me', 'any' => ['attendance.clock'],
            'about' => 'Your own time record, and clocking in and out.',
            'tasks' => ['Clock in and out', 'See your own days'],
            'assistant' => 'Read your own attendance.',
            'keywords' => ['clock in', 'clock out', 'my attendance', 'my time'],
        ],
        'leave' => [
            'title' => 'Leave Management', 'menu' => 'Workforce', 'path' => '/leave', 'any' => ['leave.view'],
            'about' => 'Leave requests and their review, and each person\'s balances by leave type and year (entitlement, used, pending, remaining).',
            'tasks' => ['File a leave request', 'Approve or reject requests', 'Set yearly entitlements on the Balances tab'],
            'assistant' => 'Find, file, review and cancel requests; read balances (your own, or anyone\'s with leave access); set a yearly entitlement.',
            'keywords' => ['leave', 'vacation', 'sick', 'time off', 'balance', 'entitlement', 'credits', 'vl', 'sl'],
        ],
        'my-leave' => [
            'title' => 'Your own leave', 'menu' => 'The SYNAPSE mobile app, or the assistant', 'path' => '', 'any' => ['leave.request'],
            'about' => 'Filing and cancelling your own leave requests, and seeing your balances.',
            'tasks' => ['File a leave request', 'Cancel one still pending', 'Check how many days you have left'],
            'assistant' => 'File or cancel your own leave, and tell you your balances.',
            'keywords' => ['my leave', 'file leave', 'my balance', 'days left', 'time off'],
        ],
        'payroll' => [
            'title' => 'Payroll — Pay runs', 'menu' => 'Workforce → Payroll', 'path' => '/payroll/runs', 'any' => ['payroll.view'],
            'about' => 'Pay worked out from the attendance records, one run at a time: a regular payroll for a date range, a 13th month, or one leaver\'s final pay. A run is generated in one click for everyone, one department or the people chosen, checked and adjusted as a draft, approved, then released to the people it pays, or voided with a reason. SSS, PhilHealth, Pag-IBIG and withholding tax are worked out from the company\'s payroll settings.',
            'tasks' => ['Generate payroll for a pay period', 'Read the checks before approving: overtime not approved, missing clock-outs, negative net pay', 'Open a payslip, add an adjustment or recompute it', 'Approve, release or void a run', 'Download the register (Excel, CSV, PDF), the bank file or every payslip as PDF'],
            'assistant' => 'Not available: the assistant does not read or change payroll. Use this screen.',
            'keywords' => ['payroll', 'pay run', 'salary', 'payslip', 'generate payroll', 'cutoff', '13th month', 'thirteenth month', 'final pay', 'last pay', 'register', 'bank file', 'release payroll', 'void payroll'],
        ],
        'payroll-people' => [
            'title' => 'Payroll — Pay & loans', 'menu' => 'Workforce → Payroll → Pay & loans', 'path' => '/payroll/people', 'any' => ['payroll.view'],
            'about' => 'Each person\'s standing allowances and deductions and the loans repaid through payroll, and who is missing a salary, a bank account or government numbers.',
            'tasks' => ['Give someone a recurring allowance or deduction', 'Record an SSS, Pag-IBIG or company loan and its amortization', 'Find people with no bank account or no salary set'],
            'assistant' => 'Not available: the assistant does not read or change payroll. Use this screen.',
            'keywords' => ['allowance', 'recurring deduction', 'loan', 'sss loan', 'pag-ibig loan', 'cash advance', 'amortization', 'pay items'],
        ],
        'remittances' => [
            'title' => 'Payroll — Remittances', 'menu' => 'Workforce → Payroll → Remittances', 'path' => '/payroll/remittances', 'any' => ['payroll.view'],
            'about' => 'A month\'s government remittances from the released pay runs: SSS, PhilHealth and Pag-IBIG contributions, employee and employer shares, and the BIR 1601-C withholding tax summary.',
            'tasks' => ['Download one agency\'s list as CSV', 'Download all four in one Excel workbook'],
            'assistant' => 'Not available: the assistant does not read payroll. Use this screen.',
            'keywords' => ['remittance', 'sss contribution', 'philhealth', 'pag-ibig', 'pagibig', 'hdmf', '1601-c', 'withholding tax', 'bir'],
        ],
        'my-payslips' => [
            'title' => 'My payslips', 'menu' => 'Workforce → Payroll (also the mobile app\'s Services)', 'path' => '/payroll/me', 'any' => ['payroll.view-own'],
            'about' => 'Your own payslips, once HR releases them: earnings, deductions, contributions, tax and take-home pay, with this year\'s totals, and each one as a PDF.',
            'tasks' => ['Open a payslip', 'Download it as PDF', 'See this year\'s gross pay, take-home pay and tax withheld'],
            'assistant' => 'Not available: the assistant never reads pay, yours included. Open this screen instead.',
            'keywords' => ['my payslip', 'payslip', 'pay slip', 'my pay', 'my salary', 'take home', 'net pay', 'tax withheld'],
        ],
        'performance' => [
            'title' => 'Performance Management', 'menu' => 'Workforce', 'path' => '/performance', 'any' => ['performance.view'],
            'about' => 'Appraisals scored against the company\'s frameworks, review cycles, and AI insights on results.',
            'tasks' => ['Launch a review cycle', 'Rate, submit and acknowledge appraisals'],
            'assistant' => 'Find and read appraisals, open and rate them, submit and acknowledge, and launch cycles.',
            'keywords' => ['appraisal', 'review', 'evaluation', 'rating', 'kpi', 'cycle'],
        ],
        'training' => [
            'title' => 'Training programs', 'menu' => 'Workforce › Training & Development', 'path' => '/training', 'any' => ['training.view'],
            'about' => 'Training programs and who is enrolled, with completion and outcomes. A program says who can join it themselves (only HR, anyone, or anyone who asks and is approved), whether completing it earns a certificate and for how long, and its budget. A program\'s page has its roster (with requests to join to approve or decline), its sessions with attendance, and its costs.',
            'tasks' => ['Create a program', 'Enroll people and record completion', 'Approve or decline a request to join', 'Schedule sessions and take attendance', 'Record a cost'],
            'assistant' => 'Everything on this screen.',
            'keywords' => ['training', 'course', 'seminar', 'enroll', 'learning', 'development', 'request to join', 'attendance', 'session'],
        ],
        'training-schedule' => [
            'title' => 'Training schedule', 'menu' => 'Workforce › Training & Development', 'path' => '/training/schedule', 'any' => ['training.view'],
            'about' => 'Every training session in a month, on the company\'s clock, with the held sessions that have no attendance taken flagged, and the programs running with no sessions yet.',
            'tasks' => ['See what training runs when', 'Find sessions with no attendance taken'],
            'assistant' => 'List sessions by program or dates.',
            'keywords' => ['training calendar', 'training schedule', 'sessions', 'when is the training'],
        ],
        'training-certificates' => [
            'title' => 'Training certificates', 'menu' => 'Workforce › Training & Development', 'path' => '/training/certificates', 'any' => ['training.view'],
            'about' => 'Every certificate training has issued — valid, expiring within 60 days, expired, or renewed by a later one — with exports and a printable certificate. Holders are told 60 days before theirs expires. Renew one by enrolling the holder in a program again.',
            'tasks' => ['Find certificates that expire soon', 'Print a certificate', 'Renew a certificate'],
            'assistant' => 'List certificates by person or standing.',
            'keywords' => ['certificate', 'certification', 'expiry', 'expiring', 'expired', 'renew', 'compliance'],
        ],
        'training-budget' => [
            'title' => 'Training budget', 'menu' => 'Workforce › Training & Development', 'path' => '/training/budget', 'any' => ['training.view'],
            'about' => 'A year\'s training budget against what was spent — by category, by month and by program. Spend adds up the costs recorded on each program.',
            'tasks' => ['Set the year\'s training budget', 'See what training has cost'],
            'assistant' => 'Read a year\'s or a program\'s budget and spend; record a cost.',
            'keywords' => ['training budget', 'training cost', 'spend', 'how much did training cost', 'cost per participant'],
        ],
        'my-training' => [
            'title' => 'My training', 'menu' => 'Workforce › Training & Development', 'path' => '/training/me', 'any' => ['training.participate'],
            'about' => 'Your training: the sessions coming up (add one to your calendar), your programs with attendance and score, requests waiting for HR, and the certificates you have earned with when each expires. Browse lists the programs you can join, or ask to join.',
            'tasks' => ['Join a program', 'Ask to join a program', 'Withdraw a request or leave before it starts', 'Print your certificate'],
            'assistant' => 'List your training and the programs you can join; join or ask to join (waits for your Confirm).',
            'keywords' => ['my training', 'join training', 'sign up for training', 'my certificate', 'my sessions', 'enrol myself'],
        ],
        'awards' => [
            'title' => 'Awards', 'menu' => 'Workforce › Awards & Recognition', 'path' => '/awards', 'any' => ['awards.view'],
            'about' => 'The awards register: every award given, by whom and why, with exports. Its sections hold the recognition wall, your points and nominations, the nominations to review and the rewards desk — each for whoever may open it.',
            'tasks' => ['Give an award', 'Edit or take back an award', 'Export the register'],
            'assistant' => 'Find awards, give, update and remove them; read the AI shortlist of who leads for each award.',
            'keywords' => ['award', 'recognition', 'employee of the month', 'citation', 'register'],
        ],
        'recognition-wall' => [
            'title' => 'Recognition wall', 'menu' => 'Workforce › Awards & Recognition (also the mobile app)', 'path' => '/awards/wall', 'any' => ['awards.participate'],
            'about' => 'Kudos colleagues send each other and the awards given in the last 90 days, with a box to thank someone and your points beside it. Kudos earn the colleague points while you have kudos with points left this month.',
            'tasks' => ['Send a colleague kudos', 'Nominate a colleague for an award', 'See who has been recognised lately'],
            'assistant' => 'Send kudos and nominate a colleague (both wait for your Confirm); read your points.',
            'keywords' => ['kudos', 'thank', 'thanks', 'shout out', 'shoutout', 'wall', 'praise', 'appreciation'],
        ],
        'my-points' => [
            'title' => 'My points', 'menu' => 'Workforce › Awards & Recognition (also the mobile app)', 'path' => '/awards/points', 'any' => ['awards.participate'],
            'about' => 'Your recognition points: the balance, the rewards they buy, your requests and every line that explains the balance. HR hands a reward over, or declines it and the points come back.',
            'tasks' => ['Redeem points for a reward', 'Cancel a request still waiting', 'See where your points came from'],
            'assistant' => 'Read your balance, kudos left this month and recent points.',
            'keywords' => ['points', 'reward', 'rewards', 'redeem', 'balance', 'voucher', 'spend points'],
        ],
        'my-nominations' => [
            'title' => 'My nominations', 'menu' => 'Workforce › Awards & Recognition (also the mobile app)', 'path' => '/awards/my-nominations', 'any' => ['awards.participate'],
            'about' => 'The colleagues you put forward for an award, and what HR decided. Only award types open to nominations can be chosen; your reason becomes the citation if it is approved.',
            'tasks' => ['Nominate a colleague', 'Withdraw a nomination still waiting'],
            'assistant' => 'Nominate a colleague (waits for your Confirm).',
            'keywords' => ['nominate', 'nomination', 'put forward', 'recommend for award'],
        ],
        'award-nominations' => [
            'title' => 'Nominations', 'menu' => 'Workforce › Awards & Recognition', 'path' => '/awards/nominations', 'any' => ['awards.manage'],
            'about' => 'What colleagues nominated, oldest first: approve to give the award and its points (the citation is editable, with an AI draft), or turn it down with a note. Its AI shortlist view ranks who the records say deserves each award. Nobody reviews a nomination they are part of.',
            'tasks' => ['Approve or turn down a nomination', 'See who leads the AI shortlist for an award'],
            'assistant' => 'Find nominations, approve or reject one (waits for your Confirm), and read the AI shortlist.',
            'keywords' => ['nomination', 'nominations', 'approve nomination', 'shortlist', 'nominee', 'front-runner'],
        ],
        'rewards-desk' => [
            'title' => 'Rewards', 'menu' => 'Workforce › Awards & Recognition', 'path' => '/awards/rewards', 'any' => ['awards.manage'],
            'about' => 'The rewards desk: requests to hand over or decline, the catalogue points buy, who holds the most points, point corrections, and what kudos are worth each month.',
            'tasks' => ['Hand over or decline a reward request', 'Add or archive a reward', 'Adjust someone\'s points', 'Set kudos points and the monthly limit'],
            'assistant' => 'Find reward requests and fulfil or decline one (waits for your Confirm); read anyone\'s points.',
            'keywords' => ['reward', 'rewards', 'redemption', 'catalogue', 'points', 'kudos settings', 'adjust points'],
        ],
        'events' => [
            'title' => 'Events & Meetings', 'menu' => 'Workforce', 'path' => '/events', 'any' => ['events.view'],
            'about' => 'Every event and meeting with its invitees and their answers, room, repeats and automatic reminders; calendar files to download. Its sections hold the rooms and your own invitations.',
            'tasks' => ['Schedule an event (once or repeating) and invite people', 'Book a room by scheduling in it', 'Send a reminder', 'Track responses'],
            'assistant' => 'Everything on this screen; it also finds free rooms.',
            'keywords' => ['event', 'meeting', 'invite', 'rsvp', 'calendar', 'reminder', 'repeat', 'recurring'],
        ],
        'rooms' => [
            'title' => 'Rooms', 'menu' => 'Workforce › Events & Meetings', 'path' => '/events/rooms', 'any' => ['events.view'],
            'about' => 'The meeting rooms and which event holds each, week by week. A room is booked by scheduling an event in it; a clash is refused with who holds it.',
            'tasks' => ['See which rooms are free this week', 'Add, edit or archive a room'],
            'assistant' => 'Find rooms free at a time.',
            'keywords' => ['room', 'rooms', 'book a room', 'booking', 'boardroom', 'conference room', 'availability'],
        ],
        'my-invitations' => [
            'title' => 'My invitations', 'menu' => 'Workforce › Events & Meetings (also the mobile app)', 'path' => '/events/me', 'any' => ['events.respond'],
            'about' => 'The events you are invited to: answer Going, Maybe or Not going (for one date or every later date of a repeating event), download one to your calendar, or subscribe so they all appear in Google, Outlook or Apple Calendar.',
            'tasks' => ['Answer an invitation', 'Subscribe your calendar to your invitations'],
            'assistant' => 'List your invitations and answer one.',
            'keywords' => ['my events', 'invitation', 'rsvp', 'going', 'subscribe', 'calendar feed', 'google calendar', 'outlook'],
        ],
        'check-in-results' => [
            'title' => 'Check-in results', 'menu' => 'Workforce › Check-ins', 'path' => '/check-ins/results', 'any' => ['check-ins.view'],
            'about' => 'How the company and each department felt at work over a day, week, two weeks, month or quarter, from the check-ins: mood, job satisfaction, engagement and how many often think about leaving, with the trend over recent periods. Each person counts once a period, however often they checked in. Confidential: a group is shown only with five or more people, smaller ones are pooled, and nobody\'s single answers are ever shown. HR sets how often people check in (every day, week, two weeks, month or quarter) or turns check-ins off here.',
            'tasks' => ['See how a month or week felt', 'Compare departments', 'Follow mood over time', 'Set how often people check in', 'Turn check-ins on or off'],
            'assistant' => 'Not in chat: read check-in results on this screen.',
            'keywords' => ['check-in', 'check ins', 'mood', 'pulse survey', 'engagement', 'job satisfaction', 'morale', 'wellbeing', 'thinking of leaving', 'check-in frequency', 'daily check-in', 'weekly check-in'],
        ],
        'my-check-in' => [
            'title' => 'My check-in', 'menu' => 'Workforce › Check-ins (also the mobile app)', 'path' => '/check-ins/me', 'any' => ['check-ins.respond'],
            'about' => 'How work is going, as often as the company asks: every day (on your working days only), week, two weeks, month or quarter. A full check-in is six quick questions; with daily, weekly or two-weekly check-ins only the first of each month is full and the rest ask the mood alone. Your recent check-ins to look back on, with a private note only you can read. Your answers are confidential: no one at the company sees them, only results for groups of five or more. You can change a check-in until its period ends.',
            'tasks' => ['Answer your check-in', 'Change your answers', 'Look back at your check-ins'],
            'assistant' => 'Not in chat: answer your check-in on this screen or in the app.',
            'keywords' => ['my check-in', 'mood', 'how am i doing', 'pulse', 'wellbeing', 'feelings', 'monthly survey', 'daily check-in', 'weekly check-in', 'no check-in today'],
        ],
        'discipline' => [
            'title' => 'Discipline', 'menu' => 'Workforce › Discipline', 'path' => '/discipline/cases', 'any' => ['discipline.view'],
            'about' => 'Incidents taken through due process (DOLE D.O. 147-15): a notice to explain with at least five calendar days to answer, the employee\'s written answer, a hearing when they ask for one, and a written notice of decision, charged under the company\'s code of conduct with penalties that climb with each repeat. Each employee\'s conduct record says where they stand.',
            'tasks' => ['Read a reported incident', 'Serve a notice to explain', 'Set and record a hearing', 'Decide a case and serve the decision', 'Open an employee\'s conduct record'],
            'assistant' => 'Nothing: disciplinary cases stay on these screens.',
            'keywords' => ['discipline', 'disciplinary', 'notice to explain', 'nte', 'memo', 'incident report', 'suspension', 'written warning', 'twin notice', 'due process', 'hearing', 'dismissal', 'conduct record'],
        ],
        'conduct-code' => [
            'title' => 'Code of conduct', 'menu' => 'Workforce › Discipline › Code of conduct', 'path' => '/discipline/code', 'any' => ['discipline.manage'],
            'about' => 'The offenses a case is charged under: how grave each is, the Labor Code ground it rests on, and the penalty for each repeat.',
            'tasks' => ['Add the standard offenses', 'Add or edit an offense and its penalties'],
            'assistant' => 'Nothing: the code is kept on this screen.',
            'keywords' => ['code of conduct', 'offense', 'penalty', 'handbook', 'company rules'],
        ],
        'report-incident' => [
            'title' => 'Report an incident', 'menu' => 'Workforce › Discipline', 'path' => '/discipline/reported', 'any' => ['discipline.report'],
            'about' => 'Report somebody breaking a rule, with the facts, for HR to read; and follow how far each report you filed got.',
            'tasks' => ['Report an incident', 'Follow your reports'],
            'assistant' => 'Nothing: incidents are reported on this screen.',
            'keywords' => ['report an incident', 'incident report', 'report employee', 'misconduct'],
        ],
        'my-notices' => [
            'title' => 'My notices', 'menu' => 'Workforce › Discipline', 'path' => '/discipline/me', 'any' => ['discipline.respond'],
            'about' => 'Notices HR has served on you: read the charge, say you received it, answer in writing, ask for a hearing, and read the decision.',
            'tasks' => ['Read a notice to explain', 'Answer it in writing', 'Ask for a hearing', 'Read a decision'],
            'assistant' => 'Nothing: your notices stay on this screen.',
            'keywords' => ['notice to explain', 'nte', 'memo', 'my notices', 'explanation', 'disciplinary'],
        ],
        'offboarding' => [
            'title' => 'Offboarding', 'menu' => 'Offboarding', 'path' => '/offboarding', 'any' => ['offboarding.view'],
            'about' => 'Exits: the reason and last day, a clearance checklist signed off by departments, the exit interview sent to the leaver, and the papers — the clearance form and, once the exit is completed, the Certificate of Employment — as PDFs.',
            'tasks' => ['Start an exit', 'Track and sign off clearance items', 'Complete, cancel or reopen an exit', 'Print the clearance form', 'Issue a Certificate of Employment'],
            'assistant' => 'Everything on this screen but the PDFs; starting, completing, deleting and bulk sign-offs wait for your confirmation.',
            'keywords' => ['exit', 'separation', 'clearance', 'offboard', 'leaving', 'clearance form', 'certificate of employment', 'coe'],
        ],
        'resignations' => [
            'title' => 'Resignations', 'menu' => 'Offboarding', 'path' => '/offboarding/resignations', 'any' => ['offboarding.view'],
            'about' => 'Resignations employees filed themselves, from the web or the app, waiting ones first, with the notice each gives (the Labor Code asks for 30 days). Accept one — agreeing the last day — and their exit and clearance start; decline one with a note they see.',
            'tasks' => ['Accept a resignation', 'Decline a resignation'],
            'assistant' => 'Not in chat: decide resignations on this screen.',
            'keywords' => ['resignation', 'resign', 'resignation letter', 'notice period', 'quit'],
        ],
        'exit-interviews' => [
            'title' => 'Exit interviews', 'menu' => 'Offboarding', 'path' => '/offboarding/interviews', 'any' => ['offboarding.view'],
            'about' => 'What leavers said in the survey sent with every exit (but a termination): why people leave, how they rate seven parts of their time here, whether they would recommend you or come back — over the last 3, 6 or 12 months — and every survey, answered or not.',
            'tasks' => ['See why people leave', 'Read one leaver\'s answers', 'Send or waive an exit interview'],
            'assistant' => 'Not in chat: read exit interviews on this screen.',
            'keywords' => ['exit interview', 'exit survey', 'why people leave', 'leaver feedback', 'turnover reasons'],
        ],
        'my-resignation' => [
            'title' => 'My resignation', 'menu' => 'Offboarding (also the mobile app)', 'path' => '/offboarding/me', 'any' => ['offboarding.resign'],
            'about' => 'File your resignation with the last day you propose, and withdraw it while HR has not decided. Once HR accepts it, follow your exit: your last day, your clearance item by item, your exit interview, and your Certificate of Employment once the exit is completed.',
            'tasks' => ['File your resignation', 'Withdraw your resignation', 'Answer your exit interview', 'Download your Certificate of Employment'],
            'assistant' => 'Not in chat: resign on this screen or in the app.',
            'keywords' => ['resign', 'resignation', 'quit', 'leave the company', 'last day', 'certificate of employment', 'coe', 'exit interview', 'clearance'],
        ],
        'attrition' => [
            'title' => 'Attrition Risk', 'menu' => 'Analytics & AI', 'path' => '/analytics/attrition', 'any' => ['analytics.attrition.view'],
            'about' => 'A model\'s estimate of how likely each active employee is to resign, with the factors behind it.',
            'tasks' => ['Run a new assessment', 'Read why someone is at watch', 'Graduate to a model trained on your own records'],
            'assistant' => 'Summaries, who is at risk, one person\'s score and factors (never pay), running and deleting assessments, and model graduation.',
            'keywords' => ['attrition', 'flight risk', 'turnover', 'resign', 'retention', 'leaving'],
        ],
        'forecast' => [
            'title' => 'Performance Forecast', 'menu' => 'Analytics & AI', 'path' => '/analytics/performance-forecast', 'any' => ['analytics.performance.view'],
            'about' => 'Each employee\'s next appraisal as a model projects it, with a range and band, checked against actual results.',
            'tasks' => ['Run a forecast', 'See who is forecast below target', 'See how accurate the last forecast was'],
            'assistant' => 'Summaries, who is in each band, one person\'s outlook, running and deleting forecasts, and model graduation.',
            'keywords' => ['forecast', 'outlook', 'projection', 'below target', 'next appraisal'],
        ],
        'promotion' => [
            'title' => 'Promotion Readiness', 'menu' => 'Analytics & AI', 'path' => '/analytics/promotion-readiness', 'any' => ['analytics.promotion.view'],
            'about' => 'How each employee\'s appraisal record compares with people who were promoted.',
            'tasks' => ['Run an assessment', 'See who is ready and who was left out'],
            'assistant' => 'Summaries, who is ready, one person\'s odds, who was left out and why, running and deleting assessments, and model graduation.',
            'keywords' => ['promotion', 'readiness', 'succession', 'promotable', 'career'],
        ],
        'reports' => [
            'title' => 'Reports', 'menu' => 'Analytics & AI', 'path' => '/reports', 'any' => ['employees.view', 'attendance.view', 'leave.view', 'recruitment.view', 'activity-logs.view', 'analytics.attrition.view', 'analytics.promotion.view', 'analytics.performance.view'],
            'about' => 'Ready-made reports with filters, charts, AI analysis and export — each one only if you may see its data.',
            'tasks' => ['Run a report with filters', 'Export it', 'Read the AI analysis'],
            'assistant' => 'Run any report you may run and analyse its figures.',
            'keywords' => ['report', 'analytics', 'export', 'chart', 'figures', 'statistics'],
        ],
        'setup-wizard' => [
            'title' => 'Setup Guide', 'menu' => 'Company Setup', 'path' => '/setup/wizard', 'any' => ['setup.company.manage'],
            'about' => 'The guided walk-through that sets a company up, step by step, from its profile to its exit checklists.',
            'tasks' => ['Finish or revisit a setup step'],
            'assistant' => 'Say which setup steps are done, skipped or still open.',
            'keywords' => ['setup', 'wizard', 'getting started', 'onboard company', 'configure'],
        ],
        'company' => [
            'title' => 'Company Profile', 'menu' => 'Company Setup', 'path' => '/setup/company', 'any' => ['setup.company.view'],
            'about' => 'The company\'s name, contact details, registrations and time zone.',
            'tasks' => ['Update the company details', 'Set the time zone'],
            'assistant' => 'Read and update the profile and time zone.',
            'keywords' => ['company', 'profile', 'time zone', 'address', 'registration', 'tin', 'logo'],
        ],
        'departments' => [
            'title' => 'Departments', 'menu' => 'Company Setup', 'path' => '/setup/departments', 'any' => ['setup.departments.view'],
            'about' => 'The org structure: departments, their heads and nesting, and positions.',
            'tasks' => ['Add or rename departments and positions', 'Nest departments', 'Archive and restore'],
            'assistant' => 'Everything on this screen.',
            'keywords' => ['department', 'org chart', 'structure', 'position', 'job title', 'team'],
        ],
        'schedule' => [
            'title' => 'Work Schedule & Holidays', 'menu' => 'Company Setup', 'path' => '/setup/schedule', 'any' => ['setup.schedule.view'],
            'about' => 'Work schedules (days and hours) and the holiday calendar. A holiday can fall on the same date every year, follow Easter (Holy Week), fall on a weekday of a month (National Heroes Day), or be kept at some sites only (a local holiday).',
            'tasks' => ['Create and edit schedules', 'Set the company default schedule', 'Add holidays', 'Add Holy Week', 'Add a local holiday for a site'],
            'assistant' => 'Everything on this screen.',
            'keywords' => ['schedule', 'shift', 'working hours', 'holiday', 'calendar', 'rest day', 'holy week', 'maundy thursday', 'good friday', 'local holiday', 'regional holiday'],
        ],
        'attendance-policies' => [
            'title' => 'Attendance Policies', 'menu' => 'Company Setup', 'path' => '/setup/attendance-policies', 'any' => ['setup.attendance-policies.view'],
            'about' => 'How a day is judged: grace periods, rounding, overtime and night-differential rules, half days, and which clock-in methods count.',
            'tasks' => ['Create and edit policies', 'Set the default', 'Preview a worked example'],
            'assistant' => 'Read policies, work examples, create, update, set the default, archive and restore.',
            'keywords' => ['policy', 'grace', 'rounding', 'overtime rule', 'night differential', 'half day'],
        ],
        'locations' => [
            'title' => 'Locations', 'menu' => 'Company Setup', 'path' => '/setup/locations', 'any' => ['setup.locations.view'],
            'about' => 'Work sites, their geofence for clocking in — a circle, or a shape drawn corner by corner — their office network (addresses, a dynamic DNS name, or addresses learned from the site\'s kiosks, QR screens and agreeing punches), the clock each keeps, and who is based where.',
            'tasks' => ['Add and edit sites', 'Draw a site\'s fence as a shape', 'Give a site its office network', 'Give a site its own time zone', 'Base people at a site'],
            'assistant' => 'Read, update, base and unbase people, archive and restore.',
            'keywords' => ['location', 'site', 'branch', 'office', 'geofence', 'polygon', 'time zone', 'timezone', 'office network', 'wifi', 'intranet', 'ip address'],
        ],
        'leave-types' => [
            'title' => 'Leave Types', 'menu' => 'Company Setup', 'path' => '/setup/leave-types', 'any' => ['setup.leave-types.view'],
            'about' => 'The kinds of leave the company offers and their yearly defaults.',
            'tasks' => ['Add and edit leave types'],
            'assistant' => 'Everything on this screen.',
            'keywords' => ['leave type', 'vacation leave', 'sick leave', 'maternity', 'paternity'],
        ],
        'payroll-settings' => [
            'title' => 'Payroll Settings', 'menu' => 'Company Setup', 'path' => '/setup/payroll', 'any' => ['setup.payroll.view'],
            'about' => 'How pay is worked out: the pay schedule (weekly, twice a month or monthly), the daily-rate factor, overtime, holiday and night premiums, the SSS, PhilHealth and Pag-IBIG tables, the withholding tax table, the 13th month\'s tax-free ceiling, the leave paid out at final pay, and the kinds of allowance and deduction.',
            'tasks' => ['Set the pay schedule', 'Update a contribution or tax table when the rates change', 'Add the kinds of allowance and deduction you use'],
            'assistant' => 'Not available: the assistant does not read or change payroll. Use this screen.',
            'keywords' => ['payroll settings', 'pay schedule', 'cutoff', 'premium', 'overtime rate', 'night differential', 'sss table', 'tax table', 'allowance type', 'deduction type'],
        ],
        'award-types' => [
            'title' => 'Award Types', 'menu' => 'Company Setup', 'path' => '/setup/award-types', 'any' => ['setup.award-types.view'],
            'about' => 'The awards the company gives and how often.',
            'tasks' => ['Add and edit award types'],
            'assistant' => 'Everything on this screen.',
            'keywords' => ['award type', 'recognition program'],
        ],
        'certificates' => [
            'title' => 'Certificates', 'menu' => 'Company Setup', 'path' => '/setup/certificates', 'any' => ['setup.certificates.view'],
            'about' => 'How the company\'s certificates look and what they say — for completed training, for awards and the Certificate of Employment — with the default design of each, and a code on every certificate that anyone can check at /verify.',
            'tasks' => ['Design a certificate: layout, colours, typefaces, background, logo and seal', 'Write its words with fields such as {{recipient_name}}', 'Add up to three signatories with their signatures', 'Choose the default design of each kind', 'Preview a design as a PDF'],
            'assistant' => 'Explaining it; designs are made and changed on this screen.',
            'keywords' => ['certificate', 'certificate design', 'certificate template', 'training certificate', 'award certificate', 'certificate of employment', 'coe', 'signature', 'verify certificate', 'qr code'],
        ],
        'kpi' => [
            'title' => 'Performance Framework', 'menu' => 'Company Setup', 'path' => '/setup/kpi', 'any' => ['setup.kpi.view'],
            'about' => 'Appraisal frameworks, KPI criteria, rating scales and review cycles.',
            'tasks' => ['Build a framework', 'Define criteria and scales', 'Plan review cycles'],
            'assistant' => 'Everything on this screen.',
            'keywords' => ['framework', 'kpi', 'criteria', 'rating scale', 'review cycle', 'appraisal form'],
        ],
        'pipelines' => [
            'title' => 'Recruitment Pipelines', 'menu' => 'Company Setup', 'path' => '/setup/recruitment-pipelines', 'any' => ['recruitment.configure-pipelines'],
            'about' => 'The hiring stages postings run on.',
            'tasks' => ['Create pipelines and order their stages'],
            'assistant' => 'Everything on this screen; removing a stage or deleting a pipeline waits for your confirmation.',
            'keywords' => ['pipeline', 'hiring stages', 'hiring process'],
        ],
        'onboarding-programs' => [
            'title' => 'Onboarding Programs', 'menu' => 'Company Setup', 'path' => '/setup/onboarding', 'any' => ['onboarding.manage-programs'],
            'about' => 'The checklists new hires\' onboarding is seeded from.',
            'tasks' => ['Create programs and their tasks'],
            'assistant' => 'Everything on this screen.',
            'keywords' => ['onboarding program', 'onboarding template', 'checklist template'],
        ],
        'offboarding-programs' => [
            'title' => 'Offboarding Programs', 'menu' => 'Company Setup', 'path' => '/setup/offboarding', 'any' => ['offboarding.manage-programs'],
            'about' => 'The clearance checklists exits are seeded from.',
            'tasks' => ['Create templates and their sign-offs'],
            'assistant' => 'Everything on this screen.',
            'keywords' => ['clearance template', 'exit checklist', 'offboarding program'],
        ],
        'notifications' => [
            'title' => 'Notifications', 'menu' => 'System', 'path' => '/system/notifications', 'any' => [],
            'about' => 'Your notifications, your email and push preferences, and — for those allowed — sending announcements.',
            'tasks' => ['Read and clear notifications', 'Choose email and push delivery', 'Send an announcement to a person, a role or everyone'],
            'assistant' => 'Read your unread notifications, mark them read, change your delivery preferences, and send announcements (always after your confirmation).',
            'keywords' => ['notification', 'inbox', 'alert', 'announcement', 'broadcast', 'email', 'push'],
        ],
        'users' => [
            'title' => 'User Management', 'menu' => 'System', 'path' => '/system/users', 'any' => ['users.view'],
            'about' => 'Sign-in accounts: who can sign in, their roles, and their status.',
            'tasks' => ['Add, edit, deactivate and archive users', 'Reset a password', 'Import users from CSV'],
            'assistant' => 'Everything except passwords, photos and import/export.',
            'keywords' => ['user', 'account', 'login', 'sign in', 'password', 'deactivate'],
        ],
        'roles' => [
            'title' => 'Roles & Permissions', 'menu' => 'System', 'path' => '/system/roles', 'any' => ['roles.view'],
            'about' => 'What each role lets its holders do.',
            'tasks' => ['Create roles and choose their permissions'],
            'assistant' => 'Everything on this screen; nobody can grant a permission they do not hold.',
            'keywords' => ['role', 'permission', 'access', 'rights', 'hr manager'],
        ],
        'activity-logs' => [
            'title' => 'Activity Logs', 'menu' => 'System', 'path' => '/system/activity-logs', 'any' => ['activity-logs.view'],
            'about' => 'The audit trail: who did what, and when.',
            'tasks' => ['Search and export the trail'],
            'assistant' => 'Search and summarise the trail (read-only).',
            'keywords' => ['audit', 'log', 'history', 'who changed', 'trail'],
        ],
        'trash' => [
            'title' => 'Trash Bin', 'menu' => 'System', 'path' => '/system/trash', 'any' => ['users.view', 'employees.view', 'setup.departments.view', 'setup.leave-types.view'],
            'about' => 'Archived records, to restore or delete for good.',
            'tasks' => ['Restore a record', 'Delete one for good', 'Empty the bin'],
            'assistant' => 'List, restore or permanently delete one record at a time; emptying stays on the screen.',
            'keywords' => ['trash', 'archive', 'archived', 'restore', 'deleted', 'recycle'],
        ],
        'data-export' => [
            'title' => 'Data Export', 'menu' => 'System', 'path' => '/system/data-export', 'any' => ['data-export.view'],
            'about' => 'A copy of the company\'s records in one archive (CSV or JSON, optionally with the uploaded files), to keep or to move to another system. Only the person who prepared an archive can download it, for 7 days.',
            'tasks' => ['Choose the kinds of record to export and prepare an archive', 'Download your archive once you are notified it is ready', 'Delete an archive'],
            'assistant' => 'Point you to it; exports are prepared and downloaded on the screen, never in chat.',
            'keywords' => ['export', 'data export', 'backup', 'back up', 'download all', 'copy of our data', 'archive', 'data portability', 'leave synapse', 'migrate'],
        ],
        'product-tour' => [
            'title' => 'Product Tour', 'menu' => 'System', 'path' => '/system/product-tour', 'any' => ['product-tour.view'],
            'about' => 'How the workspace\'s people move through the tour of the app, on the web or in the mobile app: how many runs start, walk to the end, are skipped or left part-way, and, stop by stop, how many reach each one and where people stop. Filter by version of the tour and by period.',
            'tasks' => ['See how many people finish the tour', 'Find the stop where people leave it', 'Compare the web and the mobile app tours'],
            'assistant' => 'Point you to it; the figures are read on the screen.',
            'keywords' => ['tour analytics', 'tour completion', 'tour funnel', 'who finished the tour', 'tour drop-off', 'tour stats'],
        ],
        'settings' => [
            'title' => 'Your settings', 'menu' => 'Account menu → Settings', 'path' => '/settings/profile', 'any' => [],
            'about' => 'Your own profile, password, two-step sign-in and passkeys, and light or dark appearance.',
            'tasks' => ['Update your name and email (Profile)', 'Change your password, turn on two-step sign-in or add a passkey (Security, /settings/security)', 'Switch light or dark mode (Appearance, /settings/appearance)'],
            'assistant' => 'Point you to the right page — passwords are never handled in chat.',
            'keywords' => ['my profile', 'password', 'two-factor', '2fa', 'passkey', 'dark mode', 'appearance', 'security'],
        ],
        'workspaces' => [
            'title' => 'Workspaces', 'menu' => 'The company name at the top of the sidebar', 'path' => '/workspaces', 'any' => [],
            'about' => 'The companies you belong to: switching between them, creating another, and leaving one (Settings → Workspaces, /settings/workspaces).',
            'tasks' => ['Switch to another company you work for', 'Create a workspace for another company (the switcher → Create workspace)', 'Leave a company you no longer work for (Settings → Workspaces → Leave)'],
            'assistant' => 'List your workspaces and which one you are in; switching, creating and leaving are done on screen.',
            'keywords' => ['workspace', 'company', 'switch', 'organisation', 'organization', 'create workspace', 'new company', 'leave workspace', 'leave company'],
        ],
        'assistant' => [
            'title' => 'The assistant', 'menu' => 'The Assistant button in the top bar, or ⌘J / Ctrl+J', 'path' => '', 'any' => [],
            'about' => 'This chat. It answers from the workspace\'s live records and can act for you, only within your own permissions. Changes that matter wait for your Confirm, and everything it does is recorded in the audit trail as "via assistant".',
            'tasks' => ['Ask a question in plain words', 'Ask it to do something, then confirm'],
            'assistant' => 'It cannot see pay, government ID numbers, bank details, home addresses, birth dates or passwords.',
            'keywords' => ['assistant', 'chat', 'ai', 'copilot', 'what can you do', 'shortcut'],
        ],
        'help-center' => [
            'title' => 'Help Center', 'menu' => 'Help (the question mark in the top bar) → Help Center', 'path' => '/help', 'any' => [],
            'about' => 'The user manual: a step-by-step article for every screen you can open, searchable, with "Help for this page" in the Help menu for the screen you are on.',
            'tasks' => ['Search for how to do something', 'Read the guide to a screen', 'Open the article for the page you are on'],
            'assistant' => 'Point you to the article that answers your question.',
            'keywords' => ['help center', 'manual', 'user manual', 'guide', 'documentation', 'docs', 'article', 'instructions', 'knowledge base'],
        ],
        'legal' => [
            'title' => 'Privacy Policy and Terms of Service', 'menu' => 'The links in the footer of every page', 'path' => '/privacy', 'any' => [],
            'about' => 'How personal information is handled in SYNAPSE and the rights people have over it (/privacy), and the terms of using the service (/terms).',
            'tasks' => ['Read the Privacy Policy', 'Read the Terms of Service'],
            'assistant' => 'Point you to them; privacy requests about your HR records go to your employer, or to the privacy contact in the policy.',
            'keywords' => ['privacy', 'privacy policy', 'terms', 'terms of service', 'personal data', 'data privacy', 'legal'],
        ],
        'tour' => [
            'title' => 'The product tour', 'menu' => 'Help (the question mark in the top bar) → Take the tour', 'path' => '', 'any' => [],
            'about' => 'A one-minute walk around the app — the sidebar sections you can open, search, notifications, your account menu and this assistant — shown once on your first visit, and any time again from the Help menu. When the tour gains new stops, people who already took it are offered a short "What\'s new" with just those. The mobile app has its own short tour of its tabs, replayed from Profile → Take the tour.',
            'tasks' => ['Replay the tour from the Help menu', 'Take the app\'s tour again from Profile → Take the tour'],
            'assistant' => 'Point you to it; the tour is started from the Help menu, not from chat.',
            'keywords' => ['tour', 'tutorial', 'walkthrough', 'getting started', 'show me around', 'new here', 'first time'],
        ],
    ];

    /** What each company setup step is called. */
    public const SETUP_STEPS = [
        'company' => 'Company profile', 'departments' => 'Departments', 'attendance' => 'Attendance policies',
        'schedule' => 'Work schedules & holidays', 'leave-types' => 'Leave types', 'locations' => 'Locations',
        'recruitment' => 'Recruitment pipelines', 'onboarding' => 'Onboarding programs',
        'performance' => 'Performance framework', 'awards' => 'Award types', 'offboarding' => 'Offboarding programs',
    ];

    /**
     * The screens this user may open, keyed as above.
     *
     * @return Collection<string, array<string, mixed>>
     */
    public static function for(User $user): Collection
    {
        return collect(self::SCREENS)->filter(
            fn (array $screen): bool => $screen['any'] === [] || collect($screen['any'])->contains(fn (string $p): bool => $user->can($p)),
        );
    }

    /**
     * The screens that best answer a question, best first — only ones this
     * user may open.
     *
     * @return Collection<string, array<string, mixed>>
     */
    public static function search(User $user, string $question, int $limit = 3): Collection
    {
        $words = collect(preg_split('/[^\p{L}\p{N}]+/u', Str::lower($question)) ?: [])
            ->filter(fn (string $w): bool => mb_strlen($w) > 2 && ! in_array($w, self::STOP_WORDS, true))
            ->values();
        $text = ' '.Str::lower($question).' ';

        return self::for($user)
            ->map(function (array $screen) use ($words, $text): array {
                $score = 0;

                foreach ($screen['keywords'] as $keyword) {
                    $score += str_contains($text, ' '.$keyword) ? 5 : 0;
                }

                $haystack = Str::lower($screen['title'].' '.$screen['about'].' '.implode(' ', $screen['tasks']));

                foreach ($words as $word) {
                    $score += str_contains(Str::lower($screen['title']), $word) ? 3 : (str_contains($haystack, $word) ? 1 : 0);
                }

                return [...$screen, 'score' => $score];
            })
            ->filter(fn (array $screen): bool => $screen['score'] > 0)
            ->sortByDesc('score')
            ->take($limit);
    }

    /** Words too common to point at a screen. */
    private const STOP_WORDS = ['how', 'the', 'can', 'where', 'what', 'who', 'does', 'for', 'and', 'with', 'this', 'that', 'into', 'from', 'our', 'your', 'you', 'please', 'want', 'need', 'find', 'see', 'get', 'set', 'make', 'use', 'someone', 'somebody', 'there', 'here', 'page', 'screen'];
}

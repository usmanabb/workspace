<?php
declare(strict_types=1);

final class HrPayroll
{
    public const COMPONENTS = ['basic'=>'Basic salary', 'housing'=>'Housing allowance',
        'transport'=>'Transport allowance', 'other'=>'Other allowance'];

    public static function rows(PDO $db, string $sql, array $params = []): array
    {
        $statement = $db->prepare($sql);
        $statement->execute($params);
        return $statement->columnCount() ? $statement->fetchAll() : [];
    }

    public static function record(PDO $db, string $table, int $id, bool $lock = false): array
    {
        return self::rows($db, "SELECT * FROM {$table} WHERE id=?" . ($lock ? ' FOR UPDATE' : ''), [$id])[0]
            ?? throw new DomainException('Record not found.');
    }

    public static function salary(PDO $db, int $employee, string $date): ?array
    {
        return self::rows($db, 'SELECT * FROM hr_salaries WHERE employee_id=? AND effective_from<=?
            AND (effective_to IS NULL OR effective_to>=?) ORDER BY effective_from DESC LIMIT 1',
            [$employee, $date, $date])[0] ?? null;
    }

    public static function amounts(array $salary, int $days = 1, int $monthDays = 1): array
    {
        $amounts = [];
        $total = '0.00';
        foreach (self::COMPONENTS as $key => $label) {
            $value = Decimal::divide(Decimal::multiply($salary[$key], $days, 2), $monthDays, 2);
            $amounts[$label] = 'AED ' . $value;
            $total = Decimal::add($total, $value, 2);
        }
        return [$amounts, $total];
    }

    private static function pdf(string $title, array $fields): string
    {
        $rows = '';
        foreach ($fields as $label => $value) {
            $rows .= '<tr><th>' . h($label) . '</th><td>' . h($value) . '</td></tr>';
        }
        $pdf = new Dompdf\Dompdf(['isRemoteEnabled' => false]);
        $pdf->loadHtml('<style>body{font-family:DejaVu Sans;font-size:12px;color:#24324c}
            table{width:100%;border-collapse:collapse}td,th{padding:10px;border-bottom:1px solid #dae0eb;text-align:left}
            h1{color:#253b80}</style><p>DT IT Solutions and Services</p><h1>' . h($title)
            . '</h1><table>' . $rows . '</table>', 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();
        return $pdf->output();
    }

    public static function generate(PDO $db, array $run): void
    {
        $start = new DateTimeImmutable(sprintf('%04d-%02d-01', $run['year'], $run['month']));
        $end = $start->modify('last day of this month');
        $payDate = $start->modify('first day of next month');
        if ($payDate->format('N') >= 6) {
            $payDate = $payDate->modify('next Monday');
        }
        $employees = self::rows($db, "SELECT * FROM hr_employees WHERE status='Active' AND join_date<=?",
            [$end->format('Y-m-d')]);
        self::rows($db, 'DELETE FROM hr_payslips WHERE run_id=?', [$run['id']]);
        foreach ($employees as $employee) {
            $salary = self::salary($db, (int) $employee['id'], $end->format('Y-m-d'));
            if (!$salary) {
                continue;
            }
            $from = max($start, new DateTimeImmutable($employee['join_date']));
            $days = $from->diff($end)->days + 1;
            [$amounts, $total] = self::amounts($salary, $days, (int) $end->format('j'));
            $bank = self::rows($db, 'SELECT bank_name,iban FROM hr_banks WHERE employee_id=? AND active=1 ORDER BY id DESC LIMIT 1',
                [$employee['id']])[0] ?? [];
            $pdf = self::pdf('Payslip', self::identity($employee) + [
                'Payroll period'=>$start->format('F Y'), 'Pay date'=>$payDate->format('d M Y'),
                'Payable days'=>$days . ' / ' . $end->format('j'),
                'Bank'=>$bank['bank_name'] ?? '', 'IBAN'=>$bank['iban'] ?? '',
            ] + $amounts + ['Deductions'=>'AED 0.00', 'Net salary'=>'AED ' . $total]);
            self::rows($db, 'INSERT INTO hr_payslips(employee_id,run_id,net_salary,pdf) VALUES(?,?,?,?)',
                [$employee['id'], $run['id'], $total, $pdf]);
        }
        self::rows($db, "UPDATE hr_runs SET status='Processing' WHERE id=?", [$run['id']]);
    }

    public static function certificate(PDO $db, int $employeeId, string $purpose, string $date, string $reference): void
    {
        $employee = self::record($db, 'hr_employees', $employeeId);
        $salary = self::salary($db, $employeeId, $date)
            ?? throw new DomainException('Add an effective salary structure first.');
        [$amounts, $total] = self::amounts($salary);
        $pdf = self::pdf('Salary certificate', ['Reference'=>$reference, 'Issue date'=>$date, 'Purpose'=>$purpose]
            + self::identity($employee) + ['Employment status'=>$employee['status'],
                'Nationality'=>$employee['nationality'], 'Passport number'=>$employee['passport_number']]
            + $amounts + ['Monthly salary'=>'AED ' . $total, 'Authorised signature'=>'________________________']);
        self::rows($db, 'INSERT INTO hr_certificates(employee_id,purpose,issue_date,reference,pdf) VALUES(?,?,?,?,?)',
            [$employeeId, $purpose, $date, $reference, $pdf]);
    }

    private static function identity(array $employee): array
    {
        return ['Employee'=>$employee['full_name'], 'Employee code'=>$employee['employee_code'],
            'Job title'=>$employee['job_title'], 'Join date'=>$employee['join_date'],
            'Deployment location'=>$employee['deployment_location']];
    }
}

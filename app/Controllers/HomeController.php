<?php
namespace App\Controllers;

use Core\Controller;
use App\Models\Schedule;
use App\Models\Article;
use App\Models\Event;
use App\Models\PreacherSchedule;
use Core\YouTubeFeed;

/**
 * =========================================================
 * Home Controller
 * =========================================================
 * 
 * Controller untuk halaman depan/publik
 */
class HomeController extends Controller
{
    protected $layout = 'public';
    
    /**
     * Homepage
     */
    public function index(): void
    {
        $scheduleModel = new Schedule();
        $articleModel = new Article();
        $eventModel = new Event();
        $preacherModel = new PreacherSchedule();
        
        $nextSunday = $this->getNextSunday();
        $activeSchedules = $scheduleModel->getActiveSchedules();

        // Jadwal ibadah minggu ini (hari ini s/d Minggu terdekat) mengikuti jadwal pengkhotbah,
        // agar ibadah pengganti (mis. Ibadah Raya Natal) tampil menggantikan jadwal rutin
        $weekServices = $preacherModel->getBetween(date('Y-m-d'), $nextSunday);

        if ($weekServices) {
            $schedules = $this->mapWeekServices($weekServices, $activeSchedules);
        } else {
            // Jadwal pengkhotbah minggu ini belum diisi: pakai jadwal rutin yang aktif
            $preachersByTime = [];
            foreach ($preacherModel->getByDate($nextSunday) as $p) {
                $preachersByTime[$p['service_time']] = $p;
            }

            $schedules = [];
            foreach ($activeSchedules as $s) {
                $s['preacher_name'] = $preachersByTime[$s['start_time']]['preacher_name'] ?? null;
                $schedules[] = $s;
            }
        }

        $this->view('public/home', [
            'title' => 'Selamat Datang - ' . APP_NAME,
            'schedules' => $schedules,
            'articles' => $articleModel->getPublished(3),
            'events' => $eventModel->getUpcoming(3),
            'nextSunday' => $nextSunday,
            // Kosong jika link YouTube belum diisi di Pengaturan -> section disembunyikan
            'videos' => YouTubeFeed::latest(setting('site_youtube'), 5),
            'youtubeUrl' => setting('site_youtube'),
        ]);
    }
    
    /**
     * Ubah jadwal pengkhotbah menjadi format jadwal ibadah untuk homepage.
     * Jam selesai & lokasi diambil dari jadwal rutin dengan hari & jam mulai yang sama.
     */
    private function mapWeekServices(array $weekServices, array $activeSchedules): array
    {
        $routine = [];
        foreach ($activeSchedules as $s) {
            $routine[$s['day_of_week'] . '|' . $s['start_time']] = $s;
        }

        $schedules = [];
        foreach ($weekServices as $ws) {
            $dayName = getDayName((int) date('w', strtotime($ws['schedule_date'])));
            $match = $routine[$dayName . '|' . $ws['service_time']] ?? null;

            $schedules[] = [
                'title' => $ws['service_name'],
                'day_of_week' => $dayName,
                'start_time' => $ws['service_time'],
                'end_time' => $match['end_time'] ?? null,
                'location' => $match['location'] ?? null,
                'date' => $ws['schedule_date'],
                'preacher_name' => $ws['preacher_name'],
            ];
        }

        return $schedules;
    }

    /**
     * Get next Sunday date (including today if it's Sunday)
     */
    private function getNextSunday(): string
    {
        $today = new \DateTime();
        $dayOfWeek = (int) $today->format('w'); // 0 = Sunday
        
        if ($dayOfWeek === 0) {
            return $today->format('Y-m-d');
        }
        
        $daysUntilSunday = 7 - $dayOfWeek;
        $today->modify("+{$daysUntilSunday} days");
        return $today->format('Y-m-d');
    }
    
    /**
     * Halaman jadwal pengkhotbah bulanan
     */
    public function preacherSchedule(): void
    {
        $preacherModel = new PreacherSchedule();
        
        // Ambil parameter bulan dari URL atau gunakan bulan ini
        $monthParam = $this->get('month');
        
        if ($monthParam && preg_match('/^\d{4}-\d{2}$/', $monthParam)) {
            $year = (int) substr($monthParam, 0, 4);
            $month = (int) substr($monthParam, 5, 2);
        } else {
            $month = (int) date('n');
            $year = (int) date('Y');
        }
        
        // Validasi bulan dan tahun
        if ($month < 1 || $month > 12) {
            $month = (int) date('n');
        }
        if ($year < 2020 || $year > (int) date('Y') + 10) {
            $year = (int) date('Y');
        }
        
        // Ambil jadwal bulanan (dikelompokkan per tanggal)
        $schedules = $preacherModel->getByMonthGrouped($month, $year);
        
        // Hitung bulan sebelum dan sesudah untuk navigasi
        $prevDate = new \DateTime("$year-$month-01");
        $prevDate->modify('-1 month');
        $prevMonth = $prevDate->format('Y-m');
        
        $nextDate = new \DateTime("$year-$month-01");
        $nextDate->modify('+1 month');
        $nextMonth = $nextDate->format('Y-m');
        
        $this->view('public/preacher-schedule', [
            'title' => 'Jadwal Pengkhotbah ' . getMonthName($month) . ' ' . $year . ' - ' . APP_NAME,
            'schedules' => $schedules,
            'month' => $month,
            'year' => $year,
            'monthName' => getMonthName($month),
            'prevMonth' => $prevMonth,
            'nextMonth' => $nextMonth,
        ]);
    }
}

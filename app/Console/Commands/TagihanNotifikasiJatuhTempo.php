<?php

namespace App\Console\Commands;

use App\Enums\StatusSantri;
use App\Enums\StatusTagihan;
use App\Enums\TipeNotifikasi;
use App\Models\Tagihan;
use App\Services\NotifyService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

#[Signature('tagihan:notifikasi-jatuh-tempo {--tanggal=}') ]
#[Description('Mengirim notifikasi tagihan H-3 dan lewat tempo')]
class TagihanNotifikasiJatuhTempo extends Command
{
    public function __construct(private NotifyService $notifyService)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $tanggal = $this->option('tanggal');
        $today = is_string($tanggal) && $tanggal !== ''
            ? Carbon::createFromFormat('Y-m-d', $tanggal, 'Asia/Jakarta')->startOfDay()
            : now()->timezone('Asia/Jakarta')->startOfDay();
        $h3 = $today->copy()->addDays(3)->toDateString();

        Tagihan::query()
            ->whereIn('status', [StatusTagihan::Belum, StatusTagihan::Sebagian])
            ->whereDate('jatuh_tempo', $h3)
            ->whereHas('santri', fn ($query) => $query->where('status', StatusSantri::Aktif))
            ->with(['santri:id,nama,wali_id'])
            ->orderBy('id')
            ->chunkById(200, fn ($tagihanChunk) => $tagihanChunk->each(fn (Tagihan $tagihan) => $this->notifyService->notify(
                (int) $tagihan->santri_id,
                TipeNotifikasi::TagihanH3,
                'Tagihan jatuh tempo dalam 3 hari',
                "Tagihan jatuh tempo pada tanggal {$tagihan->jatuh_tempo->format('d/m/Y')}.",
                'tagihan',
                (int) $tagihan->id,
            )));

        Tagihan::query()
            ->whereIn('status', [StatusTagihan::Belum, StatusTagihan::Sebagian])
            ->whereDate('jatuh_tempo', '<', $today->toDateString())
            ->whereHas('santri', fn ($query) => $query->where('status', StatusSantri::Aktif))
            ->with(['santri:id,nama,wali_id'])
            ->orderBy('id')
            ->chunkById(200, fn ($tagihanChunk) => $tagihanChunk->each(fn (Tagihan $tagihan) => $this->notifyService->notify(
                (int) $tagihan->santri_id,
                TipeNotifikasi::TagihanLewatTempo,
                'Tagihan telah lewat tempo',
                "Tagihan jatuh tempo pada tanggal {$tagihan->jatuh_tempo->format('d/m/Y')}.",
                'tagihan',
                (int) $tagihan->id,
            )));

        return self::SUCCESS;
    }
}

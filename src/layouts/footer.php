<?php
// src/layouts/footer.php
?>
        </main>
        <footer class="hidden md:block px-6 py-3 text-xs text-slate-400 border-t border-slate-200 bg-white">
            Sistem Pengelolaan Aset Madrasah &copy; <?= date('Y') ?>
        </footer>
    </div>

    <!-- Navigasi Bawah Khusus HP (Mobile Bottom Navigation) -->
    <nav id="mobileBottomNav"
         class="md:hidden fixed bottom-0 inset-x-0 z-30 bg-white/95 backdrop-blur border-t border-slate-200 shadow-[0_-2px_10px_rgba(0,0,0,0.06)]">
        <div class="grid grid-cols-5 h-16 text-[10px]">
            <a href="/index.php" class="flex flex-col items-center justify-center gap-1 <?= bottomNavClass('/index.php', $currentUri) ?>">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
                </svg>
                <span>Home</span>
            </a>

            <a href="/modules/aset/index.php" class="flex flex-col items-center justify-center gap-1 <?= bottomNavClass('/modules/aset', $currentUri) ?>">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                </svg>
                <span>Aset</span>
            </a>

            <a href="/modules/persediaan/index.php" class="flex flex-col items-center justify-center gap-1 <?= bottomNavClass('/modules/persediaan', $currentUri) ?>">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4"/>
                </svg>
                <span>Gudang</span>
            </a>

            <a href="/modules/sirkulasi/index.php" class="flex flex-col items-center justify-center gap-1 <?= bottomNavClass('/modules/sirkulasi', $currentUri) ?>">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/>
                </svg>
                <span>Sirkulasi</span>
            </a>

            <button type="button" onclick="openSidebar()" class="flex flex-col items-center justify-center gap-1 text-slate-500 hover:text-emerald-600">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/>
                </svg>
                <span>Menu</span>
            </button>
        </div>
    </nav>

    <script>
        function openSidebar() {
            const sidebar  = document.getElementById('mobileSidebar');
            const backdrop = document.getElementById('sidebarBackdrop');
            sidebar.classList.remove('-translate-x-full');
            backdrop.classList.remove('hidden');
            document.body.classList.add('overflow-hidden', 'md:overflow-auto');
        }

        function closeSidebar() {
            const sidebar  = document.getElementById('mobileSidebar');
            const backdrop = document.getElementById('sidebarBackdrop');
            sidebar.classList.add('-translate-x-full');
            backdrop.classList.add('hidden');
            document.body.classList.remove('overflow-hidden', 'md:overflow-auto');
        }

        // Tutup drawer jika tombol Escape ditekan atau layar diperbesar ke mode desktop
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') closeSidebar();
        });
        window.addEventListener('resize', function() {
            if (window.innerWidth >= 768) closeSidebar();
        });
    </script>
</body>
</html>
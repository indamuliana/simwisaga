<form wire:submit="login" class="card space-y-4">
 <h2 class="text-lg font-semibold">Masuk ke akun Anda</h2>

 <div>
 <label for="username" class="label">Username / NISN / NIP / Email</label>
 <input id="username" type="text" wire:model="username" class="input" autocomplete="username" autofocus>
 @error('username') <p class="error">{{ $message }}</p> @enderror
 </div>

 <div>
 <label for="password" class="label">Password</label>
 <div x-data="{ showPassword: false }" class="relative">
 <input id="password"
 type="password"
 :type="showPassword ? 'text' : 'password'"
 wire:model="password"
 class="input pr-10"
 style="padding-right: 2.5rem;"
 autocomplete="current-password">
 <button type="button"
 @click="showPassword = !showPassword"
 :aria-label="showPassword ? 'Sembunyikan password' : 'Lihat password'"
 :title="showPassword ? 'Sembunyikan password' : 'Lihat password'"
 :aria-pressed="showPassword.toString()"
 class="absolute inset-y-0 right-0 flex items-center px-3 text-text-muted hover:text-text-main focus:outline-none">
 <svg x-show="!showPassword" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
 <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
 <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
 </svg>
 <svg x-show="showPassword" x-cloak class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
 <path stroke-linecap="round" stroke-linejoin="round" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" />
 </svg>
 </button>
 </div>
 @error('password') <p class="error">{{ $message }}</p> @enderror
 </div>

 <label class="flex items-center gap-2 text-sm text-text-secondary">
 <input type="checkbox" wire:model="remember" class="rounded border-border bg-surface text-primary focus:ring-primary/40">
 Ingat saya
 </label>

 <button type="submit" class="btn btn-primary w-full" wire:loading.attr="disabled">
 <span wire:loading.remove>Masuk</span>
 <span wire:loading>Memproses...</span>
 </button>
</form>

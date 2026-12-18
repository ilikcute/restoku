<template>
    <div class="fixed inset-0 z-[100] bg-slate-50 flex flex-col h-screen overflow-hidden text-slate-800">
        <!-- Header -->
        <header
            class="flex items-center justify-between px-3 sm:px-4 h-14 bg-white border-b border-slate-200 shadow-2xs shrink-0">
            <div class="flex items-center gap-2.5 min-w-0">
                <Button icon="pi pi-arrow-left" text rounded aria-label="Back to Dashboard"
                    @click="$router.push('/')" />
                <div class="flex items-center gap-2.5 min-w-0">
                    <img v-if="tenant.logo_url" :src="tenant.logo_url" class="h-8 w-8 object-contain rounded-lg shrink-0" />
                    <h1 class="text-base sm:text-lg font-bold text-slate-900 tracking-tight truncate">
                        {{ tenant.name || "Restoku POS" }}
                    </h1>
                </div>
            </div>
            <div class="flex items-center gap-2 sm:gap-3 shrink-0">
                <div class="hidden sm:block text-right">
                    <div class="text-sm font-bold text-slate-900 tabular-nums leading-tight">
                        {{ currentTime }}
                    </div>
                    <div class="text-[11px] text-slate-500 font-medium leading-tight">
                        {{ currentDate }}
                    </div>
                </div>
                <div class="flex items-center gap-1.5">
                    <!-- Connection Status -->
                    <Tag v-if="!isOnline" value="OFFLINE" severity="danger" icon="pi pi-wifi" class="text-[10px]" />

                    <!-- Sync Status -->
                    <Button v-if="pendingSyncCount > 0" :label="isSyncing
                        ? 'Syncing...'
                        : `Pending: ${pendingSyncCount}`
                        " :icon="isSyncing
                            ? 'pi pi-spin pi-refresh'
                            : 'pi pi-cloud-upload'
                            " severity="warn" size="small" text @click="syncOfflineOrders"
                        :disabled="!isOnline || isSyncing" />
                </div>
                <Button icon="pi pi-external-link" label="Layar Pelanggan" severity="secondary" size="small" outlined
                    class="hidden md:inline-flex" @click="openCustomerDisplay" />
                <Button icon="pi pi-external-link" severity="secondary" size="small" outlined aria-label="Layar Pelanggan"
                    class="md:hidden" v-tooltip.bottom="'Layar Pelanggan'" @click="openCustomerDisplay" />
            </div>
        </header>

        <!-- Main Content -->
        <div class="relative flex flex-1 overflow-hidden">
            <!-- Left Pane: Products -->
            <div class="flex flex-col flex-1 min-w-0 p-3 sm:p-4 bg-slate-50/70">
                <!-- Search Bar -->
                <div class="relative mb-3 shrink-0">
                    <i class="pi pi-search absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-sm pointer-events-none"></i>
                    <InputText v-model="query" class="w-full !pl-10 !pr-9 !rounded-xl" :placeholder="$t('pos.search_item')" />
                    <button v-if="query" type="button" aria-label="Clear search"
                        class="absolute right-2.5 top-1/2 -translate-y-1/2 w-6 h-6 rounded-full text-slate-400 hover:text-slate-600 hover:bg-slate-100 flex items-center justify-center transition-colors"
                        @click="query = ''">
                        <i class="pi pi-times text-xs"></i>
                    </button>
                </div>

                <!-- Category Tabs -->
                <div class="shrink-0 mb-3 max-w-full overflow-hidden">
                    <div class="flex gap-2 overflow-x-auto pb-1.5 no-scrollbar scroll-smooth">
                        <button
                            class="shrink-0 px-3.5 py-2 rounded-lg text-xs font-semibold border transition-colors whitespace-nowrap"
                            :class="selectedCategoryId === null
                                ? 'bg-orange-500 text-white border-orange-500 shadow-xs'
                                : 'bg-white text-slate-600 border-slate-200 hover:border-orange-300 hover:text-orange-600'
                                " @click="selectedCategoryId = null">
                            {{ $t("pos.all_categories") }}
                        </button>
                        <button v-for="cat in categories" :key="cat.id"
                            class="shrink-0 px-3.5 py-2 rounded-lg text-xs font-semibold border transition-colors whitespace-nowrap"
                            :class="selectedCategoryId === cat.id
                                ? 'bg-orange-500 text-white border-orange-500 shadow-xs'
                                : 'bg-white text-slate-600 border-slate-200 hover:border-orange-300 hover:text-orange-600'
                                " @click="selectedCategoryId = cat.id">
                            {{ cat.name }}
                        </button>
                    </div>
                </div>

                <!-- Product Grid -->
                <div class="flex-1 overflow-y-auto app-scrollbar pb-20 lg:pb-2">
                    <!-- Loading Skeleton -->
                    <div v-if="loadingProducts"
                        class="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4 xl:grid-cols-5 2xl:grid-cols-6 p-0.5">
                        <div v-for="n in 12" :key="n"
                            class="bg-white border border-slate-200/80 rounded-xl overflow-hidden animate-pulse">
                            <div class="aspect-4/3 bg-slate-200"></div>
                            <div class="p-3 space-y-2">
                                <div class="h-3 bg-slate-200 rounded w-3/4"></div>
                                <div class="h-3 bg-slate-200 rounded w-1/2"></div>
                            </div>
                        </div>
                    </div>

                    <div v-else
                        class="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4 xl:grid-cols-5 2xl:grid-cols-6 p-0.5">
                        <div v-if="!products.length"
                            class="col-span-full flex flex-col items-center justify-center py-16 text-slate-400">
                            <i class="pi pi-search text-4xl mb-3 opacity-40"></i>
                            <p class="text-sm font-medium">{{ $t("pos.no_products_found") }}</p>
                        </div>
                        <button v-for="product in products" :key="product.id" type="button"
                            class="relative flex flex-col text-left overflow-hidden transition-all bg-white border rounded-xl hover:border-orange-400 hover:shadow-sm active:scale-[0.99] cursor-pointer group"
                            :class="cartQty(product.id) > 0 ? 'border-orange-400 ring-1 ring-orange-200' : 'border-slate-200/80'"
                            @click="addToCart(product)">
                            <div class="relative aspect-4/3 w-full bg-slate-100 flex items-center justify-center overflow-hidden">
                                <img v-if="product.image_url" :src="product.image_url" :alt="product.name"
                                    class="object-cover w-full h-full group-hover:scale-105 transition-transform duration-200" />
                                <i v-else class="text-3xl text-slate-300 pi pi-image"></i>

                                <!-- Quantity in Cart Badge -->
                                <span v-if="cartQty(product.id) > 0"
                                    class="absolute top-2 right-2 min-w-6 h-6 px-1.5 bg-orange-500 text-white rounded-full text-xs font-bold tabular-nums flex items-center justify-center shadow-sm">
                                    {{ cartQty(product.id) }}
                                </span>
                                <span v-else
                                    class="absolute top-2 right-2 bg-orange-500/90 text-white rounded-full w-7 h-7 flex items-center justify-center opacity-0 group-hover:opacity-100 transition-opacity shadow-xs">
                                    <i class="pi pi-plus text-xs"></i>
                                </span>

                                <!-- Low Stock Badge -->
                                <span v-if="product.track_stock && Number(product.stock ?? 0) <= Number(product.minimum_stock ?? 5)"
                                    class="absolute bottom-2 left-2 px-1.5 py-0.5 rounded-md text-[10px] font-semibold tabular-nums"
                                    :class="Number(product.stock ?? 0) <= 0 ? 'bg-rose-600 text-white' : 'bg-amber-500/95 text-white'">
                                    {{ Number(product.stock ?? 0) <= 0 ? 'Habis' : `Stok ${product.stock}` }}
                                </span>
                            </div>
                            <div class="p-2.5 flex-1 flex flex-col justify-between gap-1">
                                <div>
                                    <div class="text-[11px] text-slate-400 font-mono truncate" v-if="product.code">
                                        {{ product.code }}
                                    </div>
                                    <div class="text-sm font-semibold text-slate-800 line-clamp-2 leading-snug">
                                        {{ product.name }}
                                    </div>
                                </div>
                                <div class="text-orange-600 font-bold text-sm tabular-nums pt-0.5">
                                    Rp {{ money(itemGrossPrice(product)) }}
                                </div>
                            </div>
                        </button>
                    </div>

                    <!-- Pagination -->
                    <div v-if="totalProducts > perPage"
                        class="flex items-center justify-center gap-2 py-4 border-t border-slate-200/70 mt-3">
                        <Button icon="pi pi-chevron-left" text rounded severity="secondary" :disabled="currentPage <= 1"
                            @click="changePage(currentPage - 1)" />
                        <span class="text-sm text-slate-600 font-medium tabular-nums px-2">{{ currentPage }} / {{ totalPages }}</span>
                        <Button icon="pi pi-chevron-right" text rounded severity="secondary"
                            :disabled="currentPage >= totalPages" @click="changePage(currentPage + 1)" />
                    </div>
                </div>
            </div>

            <!-- Mobile / Tablet Sticky Bottom Cart Bar (< lg) -->
            <div v-if="!mobileCartOpen"
                class="lg:hidden fixed inset-x-0 bottom-0 z-20 p-3 bg-white/95 backdrop-blur-xs border-t border-slate-200 shadow-lg">
                <button type="button"
                    class="w-full flex items-center justify-between px-4 py-3 rounded-xl bg-orange-500 hover:bg-orange-600 text-white font-semibold transition-colors shadow-sm"
                    @click="mobileCartOpen = true">
                    <div class="flex items-center gap-2.5">
                        <span class="px-2 py-0.5 rounded-md bg-white/20 text-xs font-bold tabular-nums">
                            {{ totalCartQty }} item
                        </span>
                        <span class="text-sm">Lihat Keranjang</span>
                    </div>
                    <span class="text-base font-bold tabular-nums">Rp {{ money(cartTotal) }}</span>
                </button>
            </div>

            <!-- Mobile / Tablet Cart Backdrop -->
            <div v-if="mobileCartOpen"
                class="lg:hidden fixed inset-0 z-30 bg-slate-950/50 backdrop-blur-xs"
                @click="mobileCartOpen = false" />

            <!-- Right Pane: Cart Sidebar (Docked on lg+, Slide-over Drawer on < lg) -->
            <aside
                class="flex flex-col bg-white border-l border-slate-200 shrink-0 shadow-[-4px_0_15px_-3px_rgba(15,23,42,0.06)] transition-transform duration-200 lg:static lg:translate-x-0 lg:w-[370px] xl:w-[400px] lg:z-10 fixed inset-y-0 right-0 z-40 w-full max-w-md"
                :class="mobileCartOpen ? 'translate-x-0' : 'translate-x-full lg:translate-x-0'">
                <!-- Cart Header -->
                <div class="px-4 py-3 border-b border-slate-200/80 flex justify-between items-center bg-slate-50/70">
                    <div class="flex items-center gap-2 min-w-0">
                        <h2 class="text-base font-bold text-slate-900 truncate">
                            {{ $t("pos.cart_items") }}
                        </h2>
                        <span class="text-xs font-semibold px-2 py-0.5 bg-orange-100 text-orange-700 rounded-full tabular-nums">
                            {{ totalCartQty }}
                        </span>
                    </div>
                    <div class="flex items-center gap-1">
                        <Button icon="pi pi-qrcode" severity="info" rounded text size="small" @click="promptPendingOrder"
                            v-tooltip.bottom="'Muat Self-Order QR'" />
                        <Button v-if="cart.length" icon="pi pi-trash" severity="danger" rounded text size="small"
                            @click="clearCart" v-tooltip.bottom="'Kosongkan Keranjang'" />
                        <Button icon="pi pi-times" severity="secondary" rounded text size="small" class="lg:hidden"
                            aria-label="Tutup Keranjang" @click="mobileCartOpen = false" />
                    </div>
                </div>

                <!-- Cart Items -->
                <div class="flex-1 p-3 overflow-y-auto app-scrollbar">
                    <div v-if="!cart.length" class="flex flex-col items-center justify-center h-full text-slate-400">
                        <i class="pi pi-shopping-cart text-4xl mb-3 opacity-40"></i>
                        <p class="text-sm font-medium">{{ $t("pos.empty_cart") }}</p>
                    </div>

                    <div v-for="item in cart" :key="item.id"
                        class="flex items-start gap-2.5 p-2.5 mb-2 bg-white border border-slate-200/80 rounded-xl">
                        <div class="flex-1 min-w-0">
                            <div class="font-semibold text-sm text-slate-800 truncate">
                                {{ item.name }}
                            </div>
                            <div class="text-xs text-slate-500 tabular-nums">
                                Rp {{ money(itemPrice(item)) }}
                            </div>
                            <div v-if="item.notes" class="text-[11px] text-orange-600 font-medium mt-0.5 line-clamp-1">
                                Catatan: {{ item.notes }}
                            </div>
                            <button type="button" @click="editItemNote(item)"
                                class="text-[11px] font-medium text-orange-600 hover:underline mt-0.5">
                                {{ item.notes ? 'Ubah catatan' : $t('pos.add_note') }}
                            </button>
                        </div>
                        <div class="flex flex-col items-end gap-1.5 shrink-0">
                            <div class="flex items-center gap-1.5">
                                <span class="font-bold text-sm text-slate-900 tabular-nums">
                                    Rp {{ money(item.qty * itemPrice(item)) }}
                                </span>
                                <button type="button" aria-label="Hapus item"
                                    class="w-5 h-5 rounded text-slate-400 hover:text-rose-600 hover:bg-rose-50 flex items-center justify-center transition-colors"
                                    @click="removeFromCart(item)">
                                    <i class="pi pi-times text-[10px]"></i>
                                </button>
                            </div>
                            <div class="flex items-center gap-1.5">
                                <Button icon="pi pi-minus" severity="secondary" rounded outlined size="small"
                                    class="!w-7 !h-7 !p-0 flex items-center justify-center" @click="decreaseQty(item)" />
                                <span class="w-6 text-center text-sm font-semibold tabular-nums">{{ item.qty }}</span>
                                <Button icon="pi pi-plus" severity="secondary" rounded outlined size="small"
                                    class="!w-7 !h-7 !p-0 flex items-center justify-center" @click="addToCart(item)" />
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Cart Footer / Summary -->
                <div class="p-4 bg-slate-50 border-t border-slate-200 space-y-3">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-semibold text-slate-600 uppercase tracking-wider">{{
                            $t("pos.order_type")
                        }}</span>
                        <Select v-model="orderType" :options="orderTypes" optionLabel="label" optionValue="value"
                            class="w-44 text-xs" />
                    </div>
                    <div class="space-y-1 pt-2 border-t border-slate-200/80">
                        <div class="flex justify-between items-center text-slate-500 text-xs tabular-nums">
                            <span>{{ $t("pos.subtotal") }}</span>
                            <span>Rp {{ money(cartSubtotal) }}</span>
                        </div>
                        <div v-if="cartPromotionDiscount > 0" class="flex justify-between items-center text-emerald-600 text-xs tabular-nums">
                            <span>Diskon</span>
                            <span>-Rp {{ money(cartPromotionDiscount) }}</span>
                        </div>
                        <div class="flex justify-between items-baseline pt-1">
                            <span class="text-slate-700 font-semibold text-sm">{{ $t("pos.total") }}</span>
                            <span class="text-2xl font-bold text-slate-900 tabular-nums">Rp {{ money(cartTotal) }}</span>
                        </div>
                    </div>
                    <Button :label="$t('pos.proceed')" icon="pi pi-arrow-right" iconPos="right"
                        class="w-full h-12 text-base font-bold !bg-orange-500 hover:!bg-orange-600 !border-none !text-white !rounded-xl"
                        :disabled="!cart.length" @click="openPaymentModal" />
                </div>
            </aside>
        </div>

        <!-- Payment Modal -->
        <Dialog v-model:visible="showPayment" :header="$t('checkout.process_payment')" modal
            class="w-full max-w-[920px] mx-4 overflow-hidden" :pt="{ content: { class: 'p-0 overflow-hidden' } }">
            <div class="flex flex-col md:flex-row md:min-h-[520px] max-h-[88vh] overflow-y-auto md:overflow-hidden">
                <!-- Left Side: Summary & Meta -->
                <div class="w-full md:w-[38%] bg-slate-50 p-4 md:border-r border-slate-200/80 flex flex-col gap-3 overflow-y-auto app-scrollbar">
                    <div>
                        <h3 class="text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-2.5">
                            Ringkasan & Detail
                        </h3>
                        <div class="space-y-2 tabular-nums">
                            <div class="flex justify-between text-sm text-slate-600">
                                <span>{{ $t("pos.subtotal") }} (Gross)</span>
                                <span class="font-medium">Rp {{ money(cartGrossSubtotal) }}</span>
                            </div>
                            <div v-if="cartPromotionDiscount > 0" class="flex justify-between text-sm text-rose-600">
                                <span>Total Diskon</span>
                                <span class="font-medium">-Rp {{ money(cartPromotionDiscount) }}</span>
                            </div>
                            <div v-if="cartServiceCharge > 0" class="flex justify-between text-sm text-slate-600">
                                <span>{{ $t("pos.service_charge") }}</span>
                                <span class="font-medium">Rp {{ money(cartServiceCharge) }}</span>
                            </div>
                            <div v-if="cartTax > 0" class="flex justify-between text-sm text-slate-600">
                                <span>{{ $t("pos.tax") }}</span>
                                <span class="font-medium">Rp {{ money(cartTax) }}</span>
                            </div>
                            <div v-if="cartRounding !== 0"
                                class="flex justify-between text-sm text-amber-600">
                                <span>{{ $t("pos.rounding") }}</span>
                                <span class="font-medium">Rp {{ money(cartRounding) }}</span>
                            </div>
                        </div>
                    </div>

                    <!-- Meta Inputs & Customer -->
                    <div class="space-y-2.5 pt-3 border-t border-slate-200">
                        <div>
                            <label class="text-[11px] font-semibold text-slate-600 uppercase block mb-1">Nomor Meja</label>
                            <InputText v-model="tableNumber" class="w-full h-9 text-sm font-semibold"
                                placeholder="Contoh: 01, A1, dll" />
                        </div>

                        <div>
                            <label class="text-[11px] font-semibold text-slate-600 uppercase block mb-1">{{
                                $t("checkout.customer") }}</label>
                            <div class="flex gap-2">
                                <Select v-model="selectedCustomer" :options="customers" filter optionLabel="name"
                                    :placeholder="$t('checkout.select_customer')" class="flex-1 h-9 text-xs" showClear />
                                <Button icon="pi pi-plus" severity="secondary" outlined class="h-9 w-9 p-0 shrink-0"
                                    @click="showAddCustomer = true" />
                            </div>
                        </div>

                        <div>
                            <label class="text-[11px] font-semibold text-slate-600 uppercase block mb-1">{{
                                $t("checkout.financial_account") }}</label>
                            <Select v-model="accountId" :options="accounts" optionLabel="name" optionValue="id"
                                class="w-full h-9 text-xs" />
                        </div>
                    </div>

                    <div class="mt-auto bg-white p-4 rounded-xl border border-orange-200 text-center">
                        <span class="text-[11px] font-semibold text-orange-600 uppercase block mb-0.5">Total Tagihan</span>
                        <div class="text-3xl font-bold text-slate-900 tracking-tight tabular-nums">
                            Rp {{ money(cartTotal) }}
                        </div>
                    </div>
                </div>

                <!-- Right Side: Payment Logic -->
                <div class="flex-1 p-5 flex flex-col overflow-y-auto app-scrollbar bg-white">
                    <div class="flex-1 space-y-4">
                        <!-- Payment Method -->
                        <div class="space-y-1.5">
                            <label class="text-[11px] font-semibold text-slate-600 uppercase tracking-wider block">{{
                                $t("checkout.payment_method") }}</label>
                            <div class="grid grid-cols-3 sm:grid-cols-5 gap-2">
                                <button v-for="method in paymentMethods" :key="method.value" type="button"
                                    class="h-10 rounded-xl font-semibold text-xs transition-colors flex items-center justify-center border px-2"
                                    :class="paymentMethod === method.value
                                        ? 'bg-orange-50 text-orange-700 border-orange-500 ring-1 ring-orange-200'
                                        : 'bg-white text-slate-600 border-slate-200 hover:border-slate-300'
                                        " @click="selectPaymentMethod(method.value)">
                                    {{ method.label }}
                                </button>
                            </div>
                        </div>

                        <!-- Cash Input Area -->
                        <div v-if="paymentMethod === 'cash'" class="space-y-3">
                            <div class="bg-slate-50 p-3.5 rounded-xl border border-slate-200/80">
                                <label class="text-[11px] font-semibold text-slate-500 uppercase block mb-1">Tunai Diterima (Cash In)</label>
                                <InputNumber v-model="paidAmount" class="w-full" mode="decimal" :min="0" autofocus
                                    fluid
                                    inputClass="text-2xl font-bold text-right text-slate-900 tabular-nums bg-transparent border-none" />
                            </div>

                            <div class="grid grid-cols-3 sm:grid-cols-4 gap-1.5">
                                <button v-for="denom in quickCashDenominations" :key="denom" type="button"
                                    class="py-2 text-xs font-semibold tabular-nums rounded-lg border transition-colors"
                                    :class="paidAmount === denom
                                        ? 'bg-orange-500 text-white border-orange-500'
                                        : 'bg-white text-slate-700 border-slate-200 hover:border-orange-300'
                                        " @click="paidAmount = denom">
                                    {{ money(denom) }}
                                </button>
                                <button type="button"
                                    class="py-2 text-xs font-bold rounded-lg border border-orange-200 bg-orange-50 text-orange-700 hover:bg-orange-100 transition-colors"
                                    @click="paidAmount = cartTotal">
                                    UANG PAS
                                </button>
                            </div>
                        </div>

                        <!-- Split Payment Area -->
                        <div v-else-if="paymentMethod === 'split'" class="space-y-3">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div class="bg-slate-50 p-3 rounded-xl border border-slate-200/80">
                                    <label class="text-[11px] font-semibold text-slate-600 uppercase block mb-1">Tunai (Cash)</label>
                                    <InputNumber v-model="splitCashAmount" class="w-full" mode="decimal" :min="0" fluid
                                        inputClass="text-xl font-bold text-right text-slate-900 tabular-nums" />
                                </div>
                                <div class="bg-slate-50 p-3 rounded-xl border border-slate-200/80">
                                    <label class="text-[11px] font-semibold text-slate-600 uppercase block mb-1">Non-Tunai (QRIS / Kartu)</label>
                                    <InputNumber v-model="splitNonCashAmount" class="w-full" mode="decimal" :min="0" fluid
                                        inputClass="text-xl font-bold text-right text-slate-900 tabular-nums" />
                                </div>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <button type="button"
                                    class="px-3 py-1.5 rounded-lg text-xs font-semibold border border-slate-200 bg-white text-slate-700 hover:border-orange-300 hover:text-orange-700 transition-colors"
                                    @click="fillSplitRemainingToNonCash">
                                    Sisa ke Non-Tunai
                                </button>
                                <button type="button"
                                    class="px-3 py-1.5 rounded-lg text-xs font-semibold border border-slate-200 bg-white text-slate-700 hover:border-orange-300 hover:text-orange-700 transition-colors"
                                    @click="fillSplitHalf">
                                    Bagi 50 / 50
                                </button>
                            </div>
                            <div class="p-3 rounded-xl border text-xs flex justify-between items-center tabular-nums"
                                :class="splitDiff >= 0 ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-rose-50 border-rose-200 text-rose-700'">
                                <span class="font-semibold">
                                    {{ splitDiff >= 0 ? 'Total Split Terpenuhi' : 'Masih Kurang' }}
                                </span>
                                <span class="font-bold text-sm">
                                    {{ splitDiff >= 0 ? `Rp ${money(splitTotal)}` : `-Rp ${money(Math.abs(splitDiff))}` }}
                                </span>
                            </div>
                        </div>

                        <!-- Non-cash info -->
                        <div v-else class="p-4 rounded-xl bg-slate-50 border border-slate-200/80 text-sm text-slate-600 flex items-center gap-3">
                            <i class="pi pi-check-circle text-emerald-600 text-lg shrink-0"></i>
                            <span>Pembayaran non-tunai sebesar <strong class="text-slate-900 tabular-nums">Rp {{ money(cartTotal) }}</strong> akan tercatat otomatis ke rekening terpilih.</span>
                        </div>
                    </div>

                    <!-- Footer: Change & Confirm -->
                    <div class="pt-4 mt-4 border-t border-slate-100 space-y-3">
                        <div v-if="paymentMethod === 'cash' || paymentMethod === 'split'"
                            class="px-4 py-2.5 bg-slate-900 rounded-xl flex justify-between items-center">
                            <span class="text-slate-400 font-semibold uppercase text-[11px] tracking-wider">{{
                                $t("checkout.change_due") }}</span>
                            <span class="text-xl font-bold tabular-nums" :class="effectiveChange >= 0
                                ? 'text-emerald-400'
                                : 'text-rose-400'
                                ">
                                Rp {{ money(Math.max(0, effectiveChange)) }}
                            </span>
                        </div>

                        <div class="flex gap-2">
                            <Button :label="$t('common.cancel')" severity="secondary" text
                                class="flex-1 h-11 font-semibold text-sm" @click="showPayment = false" />
                            <Button :label="$t('checkout.confirm_payment')" icon="pi pi-check"
                                class="flex-[2] h-11 text-base font-bold !bg-emerald-600 hover:!bg-emerald-700 !border-none !text-white !rounded-xl"
                                :loading="saving" :disabled="!canConfirmPayment"
                                @click="checkout" />
                        </div>
                    </div>
                </div>
            </div>
        </Dialog>

        <!-- Receipt Modal -->
        <Dialog v-model:visible="showReceipt" :header="$t('checkout.success_title')" modal :closable="false"
            class="w-[400px]">
            <div class="text-center pt-4">
                <i class="pi pi-check-circle text-green-500 text-6xl mb-4"></i>
                <h2 class="text-xl font-bold mb-2">
                    {{ $t("checkout.success_title") }}
                </h2>
                <p class="text-slate-500 mb-6">
                    Order {{ lastOrder?.order_number }} has been processed
                    successfully.
                </p>

                <div class="bg-slate-50 p-4 rounded-xl text-left text-sm font-mono mb-6 space-y-1">
                    <div class="flex justify-between">
                        <span>{{ $t("pos.subtotal") }}:</span>
                        <span>Rp {{ money(lastOrder?.subtotal) }}</span>
                    </div>
                    <div v-if="lastOrder?.discount_amount > 0" class="flex justify-between text-red-500">
                        <span>Diskon:</span>
                        <span>-Rp {{ money(lastOrder?.discount_amount) }}</span>
                    </div>
                    <div v-if="lastOrder?.service_charge > 0" class="flex justify-between">
                        <span>{{ $t("pos.service_charge") }}:</span>
                        <span>Rp {{ money(lastOrder?.service_charge) }}</span>
                    </div>
                    <div v-if="lastOrder?.tax_amount > 0" class="flex justify-between">
                        <span>{{ $t("pos.tax") }}:</span>
                        <span>Rp {{ money(lastOrder?.tax_amount) }}</span>
                    </div>
                    <div v-if="lastOrder?.rounding != 0" class="flex justify-between">
                        <span>{{ $t("pos.rounding") }}:</span>
                        <span>Rp {{ money(lastOrder?.rounding) }}</span>
                    </div>
                    <div class="flex justify-between border-t border-slate-200 mt-2 pt-2 font-bold text-lg">
                        <span>{{ $t("pos.total") }}:</span>
                        <span>Rp {{ money(lastOrder?.total_amount) }}</span>
                    </div>
                    <div v-if="lastOrder?.payment_method === 'split'" class="space-y-1 mt-2 pt-2 border-t border-slate-200 text-xs">
                        <div class="flex justify-between">
                            <span>Tunai:</span>
                            <span>Rp {{ money(lastOrder?.cash_amount) }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span>Non-Tunai:</span>
                            <span>Rp {{ money(lastOrder?.non_cash_amount) }}</span>
                        </div>
                    </div>
                    <div v-else class="flex justify-between mt-2 pt-2 border-t border-slate-200">
                        <span>{{ $t("checkout.cash_given") }}:</span>
                        <span>Rp {{ money(lastOrder?.paid_amount) }}</span>
                    </div>
                    <div v-if="lastOrder?.payment_method === 'cash' || (lastOrder?.payment_method === 'split' && lastOrder?.change_amount > 0)"
                        class="flex justify-between font-bold text-green-600">
                        <span>{{ $t("checkout.change_due") }}:</span>
                        <span>Rp {{ money(lastOrder?.change_amount) }}</span>
                    </div>
                </div>

                <div class="flex flex-col gap-2">
                    <Button :label="$t('checkout.print_receipt')" icon="pi pi-print" @click="printReceipt" />
                    <Button :label="$t('checkout.send_wa')" icon="pi pi-whatsapp" severity="success"
                        @click="sendWhatsApp" />
                    <Button :label="$t('checkout.new_order')" severity="secondary" class="mt-2" @click="resetPOS" />
                </div>
            </div>
        </Dialog>
        <!-- Printable Receipt (Hidden from screen, visible on print) -->
        <div id="printable-receipt"
            class="print-block bg-white text-black p-4 font-mono text-sm max-w-[300px] mx-auto hidden">
            <div class="text-center font-bold text-lg mb-2">{{ (tenant.name || 'RESTOKU').toUpperCase() }}</div>
            <div class="text-center text-xs mb-4">
                <div>Receipt: {{ lastOrder?.order_number }}</div>
                <div>
                    {{
                        new Date(lastOrder?.created_at).toLocaleString("id-ID")
                    }}
                </div>
                <div v-if="lastOrder?.customer_name">
                    Customer: {{ lastOrder?.customer_name }}
                </div>
            </div>

            <div class="border-t border-dashed border-black my-2"></div>

            <div v-for="item in lastOrder?.items" :key="item.id" class="mb-2 text-xs">
                <div>{{ item.product_name || item.product?.name }}</div>
                <div class="flex justify-between">
                    <span>{{ item.quantity }} x Rp {{ money(item.price) }}</span>
                    <span>Rp {{ money(item.subtotal) }}</span>
                </div>
            </div>

            <div class="border-t border-dashed border-black my-2"></div>

            <div class="text-xs space-y-1">
                <div class="flex justify-between">
                    <span>Subtotal:</span>
                    <span>Rp {{ money(lastOrder?.subtotal) }}</span>
                </div>
                <div v-if="lastOrder?.discount_amount > 0" class="flex justify-between">
                    <span>Discount:</span>
                    <span>-Rp {{ money(lastOrder?.discount_amount) }}</span>
                </div>
                <div v-if="lastOrder?.service_charge > 0" class="flex justify-between">
                    <span>Service:</span>
                    <span>Rp {{ money(lastOrder?.service_charge) }}</span>
                </div>
                <div v-if="lastOrder?.tax_amount > 0" class="flex justify-between">
                    <span>Tax (PPN):</span>
                    <span>Rp {{ money(lastOrder?.tax_amount) }}</span>
                </div>
                <div v-if="lastOrder?.rounding != 0" class="flex justify-between">
                    <span>Rounding:</span>
                    <span>Rp {{ money(lastOrder?.rounding) }}</span>
                </div>

                <div class="border-t border-dashed border-black my-1"></div>

                <div class="flex justify-between font-bold text-sm">
                    <span>GRAND TOTAL:</span>
                    <span>Rp {{ money(lastOrder?.total_amount) }}</span>
                </div>

                <div class="flex justify-between mt-2">
                    <span>Paid ({{ lastOrder?.payment_method }}):</span>
                    <span>Rp {{ money(lastOrder?.paid_amount) }}</span>
                </div>
                <div v-if="lastOrder?.payment_method === 'split'" class="text-[11px]">
                    <div class="flex justify-between">
                        <span>- Cash:</span>
                        <span>Rp {{ money(lastOrder?.cash_amount) }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span>- Non-Cash:</span>
                        <span>Rp {{ money(lastOrder?.non_cash_amount) }}</span>
                    </div>
                </div>
                <div v-if="lastOrder?.payment_method === 'cash' || (lastOrder?.payment_method === 'split' && lastOrder?.change_amount > 0)" class="flex justify-between font-bold">
                    <span>Change:</span>
                    <span>Rp {{ money(lastOrder?.change_amount) }}</span>
                </div>
            </div>

            <div class="border-t border-dashed border-black my-2"></div>
            <div class="text-center text-xs mt-4">
                Thank you for your visit!
            </div>
        </div>

        <!-- Pending Order QR Token Dialog -->
        <Dialog v-model:visible="showQrTokenDialog" header="Muat Pesanan Self-Order (QR)" modal class="w-[380px]">
            <div class="space-y-3 pt-2">
                <label class="text-xs font-bold text-slate-500 uppercase block">Token QR Pelanggan</label>
                <InputText v-model="qrTokenInput" class="w-full" placeholder="Contoh: PO-ABC123"
                    @keyup.enter="submitQrToken" autofocus />
            </div>
            <template #footer>
                <Button :label="$t('common.cancel')" severity="secondary" text @click="showQrTokenDialog = false" />
                <Button label="Muat Pesanan" icon="pi pi-check" :loading="loading"
                    class="!bg-orange-500 hover:!bg-orange-600 !border-none" @click="submitQrToken" />
            </template>
        </Dialog>

        <!-- Item Note Dialog -->
        <Dialog v-model:visible="showNoteDialog" :header="`Catatan: ${noteTargetItem?.name || ''}`" modal class="w-[380px]">
            <div class="space-y-3 pt-2">
                <InputText v-model="noteInput" class="w-full" placeholder="Contoh: Tidak pedas, tanpa bawang"
                    @keyup.enter="saveItemNote" autofocus />
            </div>
            <template #footer>
                <Button :label="$t('common.cancel')" severity="secondary" text @click="showNoteDialog = false" />
                <Button :label="$t('common.save')" icon="pi pi-check"
                    class="!bg-emerald-600 hover:!bg-emerald-700 !border-none" @click="saveItemNote" />
            </template>
        </Dialog>

        <!-- Quick Add Customer Dialog -->
        <Dialog v-model:visible="showAddCustomer" :header="`${$t('common.add')} ${$t('checkout.customer')}`" modal
            class="w-[350px]">
            <div class="space-y-4 pt-2">
                <div class="space-y-2">
                    <label class="text-sm font-medium">{{
                        $t("common.name")
                    }}</label>
                    <InputText v-model="newCustomer.name" class="w-full"
                        :placeholder="`${$t('common.add')} ${$t('common.name')}`" />
                </div>
                <div class="space-y-2">
                    <label class="text-sm font-medium">Telepon</label>
                    <InputText v-model="newCustomer.phone" class="w-full" placeholder="No. Telepon" />
                </div>
            </div>
            <template #footer>
                <Button :label="$t('common.cancel')" severity="secondary" text @click="showAddCustomer = false" />
                <Button :label="$t('common.save')" icon="pi pi-check" :loading="savingCustomer"
                    @click="quickAddCustomer" />
            </template>
        </Dialog>

        <!-- Shift Notice Dialog -->
        <Dialog v-model:visible="showShiftNotice" header="Shift Belum Dibuka" modal :closable="false" class="w-[400px]">
            <div class="flex flex-col items-center py-4 text-center">
                <div class="w-16 h-16 bg-amber-100 text-amber-600 rounded-full flex items-center justify-center mb-4">
                    <i class="pi pi-exclamation-triangle text-3xl"></i>
                </div>
                <h3 class="text-lg font-bold mb-2">
                    {{
                        activeShift && activeShift.is_expired
                            ? "Shift Kadaluwarsa"
                            : "Shift Dibutuhkan"
                    }}
                </h3>
                <p class="text-slate-600 mb-6" v-if="activeShift && activeShift.is_expired">
                    Shift Anda dari tanggal
                    <strong>{{
                        new Date(activeShift.start_time).toLocaleDateString(
                            "id-ID",
                        )
                    }}</strong>
                    sudah melewati batas waktu. Silakan tutup shift tersebut
                    terlebih dahulu sebelum memulai hari baru.
                </p>
                <p class="text-slate-600 mb-6" v-else>
                    Anda harus membuka Shift terlebih dahulu sebelum dapat
                    melakukan transaksi penjualan di POS.
                </p>
                <div class="flex gap-3 w-full">
                    <Button label="Kembali ke Dashboard" severity="secondary" class="flex-1"
                        @click="$router.push('/')" />
                    <Button :label="activeShift && activeShift.is_expired
                        ? 'Tutup Shift & Kelola'
                        : 'Buka Shift Sekarang'
                        " severity="primary" class="flex-1" @click="$router.push('/sales/shifts')" />
                </div>
            </div>
        </Dialog>
    </div>
</template>

<script setup>
import { computed, ref, watch, onMounted, onUnmounted } from "vue";
import { useRouter } from "vue-router";
import { useToast } from "primevue/usetoast";
import { useAuthStore } from "@/stores/auth";
import { money } from "@/utils/formatters";
import echo from "@/echo";
import { financeApi } from "@/api/finance";
import { productApi, categoryApi, customerApi, promotionApi } from "@/api/master";
import { orderApi, shiftApi } from "@/api/sales";
import {
    db,
    syncProductsToLocal,
    syncCategoriesToLocal,
    saveOrderOffline,
    getPendingOrders,
    markOrderSynced,
    markOrderFailed,
} from "@/api/db";
import { v4 as uuidv4 } from "uuid";
import Button from "primevue/button";
import InputText from "primevue/inputtext";
import InputNumber from "primevue/inputnumber";
import Select from "primevue/select";
import Dialog from "primevue/dialog";
import Tag from "primevue/tag";

const router = useRouter();
const toast = useToast();
const authStore = useAuthStore();
const tenant = computed(
    () => authStore.user?.relationships?.tenant?.data?.attributes || {},
);
const currentTenantId = computed(
    () => authStore.user?.relationships?.tenant?.data?.id || authStore.user?.tenant_id || null,
);

const products = ref([]);
const categories = ref([]);
const accounts = ref([]);
const customers = ref([]);
const cart = ref([]);
const isOnline = ref(navigator.onLine);
const pendingSyncCount = ref(0);
const isSyncing = ref(false);
const query = ref("");
const selectedCategoryId = ref(null);
const selectedCustomer = ref(null);
const promotions = ref([]);

const orderTypes = computed(() => [
    { label: "Makan Ditempat/Bungkus", value: "regular" },
    { label: "Ojek Online (Ojol)", value: "ojol" },
    { label: "Grosir/Partai", value: "wholesale" },
]);
const orderType = ref("regular");

import { useI18n } from "vue-i18n";
const { t: $t } = useI18n();

const paymentMethods = [
    { label: "Cash", value: "cash" },
    { label: "QRIS", value: "qris" },
    { label: "Transfer", value: "transfer" },
    { label: "Debit/Kredit", value: "debit" },
    { label: "Split", value: "split" },
];
const paymentMethod = ref("cash");
const accountId = ref(null);
const customerName = ref("");
const paidAmount = ref(0);
const splitCashAmount = ref(0);
const splitNonCashAmount = ref(0);
const mobileCartOpen = ref(false);

const showPayment = ref(false);
const showReceipt = ref(false);
const idempotencyKey = ref(uuidv4());

// Quick cash denominations — pecahan umum Rupiah
const quickCashDenominations = [
    5000,
    10000,
    20000,
    50000,
    100000,
    200000,
    500000,
    1000000,
];
const showAddCustomer = ref(false);
const saving = ref(false);
const savingCustomer = ref(false);
const activeShift = ref(null);
const showShiftNotice = ref(false);
const loading = ref(false);
const lastOrder = ref(null);
const newCustomer = ref({ name: "", phone: "" });
const tableNumber = ref("");
const pendingOrderToken = ref(null);
const showQrTokenDialog = ref(false);
const qrTokenInput = ref("");
const showNoteDialog = ref(false);
const noteTargetItem = ref(null);
const noteInput = ref("");

const currentTime = ref("");
const currentDate = ref("");
let timer = null;
let syncTimer = null;

// Pagination state
const loadingProducts = ref(false);
const totalProducts = ref(0);
const currentPage = ref(1);
const perPage = 48;
const totalPages = computed(() => Math.ceil(totalProducts.value / perPage));

// Debounce timer for search
let searchTimer = null;

watch(query, () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        currentPage.value = 1;
        loadProducts();
    }, 400);
});

watch(selectedCategoryId, () => {
    currentPage.value = 1;
    loadProducts();
});

async function loadProducts() {
    loadingProducts.value = true;
    try {
        if (isOnline.value) {
            const params = {
                page: currentPage.value,
                per_page: perPage,
                is_active: 1,
            };
            if (query.value) params.q = query.value;
            if (selectedCategoryId.value)
                params.category_id = selectedCategoryId.value;

            const res = await productApi.getAll(params);
            const result = res?.data?.data || {};
            products.value = result.data || [];
            totalProducts.value = result.meta?.total || 0;

            // Background: Ambil semua produk untuk cache offline (hanya sesekali atau di bootstrap)
        } else {
            // Offline: Cari di IndexedDB
            let collection = db.products.where("is_active").equals(1);

            if (selectedCategoryId.value) {
                collection = collection.and(
                    (p) => p.category_id === selectedCategoryId.value,
                );
            }

            if (query.value) {
                const q = query.value.toLowerCase();
                collection = collection.and(
                    (p) =>
                        p.name.toLowerCase().includes(q) ||
                        p.code.toLowerCase().includes(q),
                );
            }

            totalProducts.value = await collection.count();
            products.value = await collection
                .offset((currentPage.value - 1) * perPage)
                .limit(perPage)
                .toArray();
        }
    } catch (error) {
        console.error("Load Products Error:", error);
        toast.add({
            severity: "error",
            summary: "Error",
            detail: "Gagal memuat produk.",
        });
    } finally {
        loadingProducts.value = false;
    }
}

function changePage(page) {
    currentPage.value = page;
    loadProducts();
}

function itemGrossPrice(item) {
    let price = item.price;
    if (orderType.value === "ojol") {
        price = item.ojol_price > 0 ? item.ojol_price : item.price;
    } else if (orderType.value === "wholesale") {
        price = item.wholesale_price > 0 ? item.wholesale_price : item.price;
    }
    return price;
}

function itemProductDiscount(item) {
    if (orderType.value === "ojol") {
        return item.ojol_discount || 0;
    } else if (orderType.value === "wholesale") {
        return item.wholesale_discount || 0;
    }
    return item.discount_amount || 0;
}

function getAppliedPromotion(item, grossSubtotal) {
    const price = itemGrossPrice(item);
    const qty = item.qty || 1;
    
    let stackableDiscountTotal = 0;
    let stackableId = null;
    let nonStackablePromos = [];

    promotions.value.forEach(promo => {
        if (promo.type === 'announcement') return;
        if (promo.min_purchase > 0 && grossSubtotal < promo.min_purchase) return;
        
        let isApplicable = false;
        if (promo.applicable_type === 'all') {
            isApplicable = true;
        } else if (promo.applicable_type === 'products' && (promo.product_ids || []).includes(item.id)) {
            isApplicable = true;
        } else if (promo.applicable_type === 'categories' && (promo.category_ids || []).includes(item.category_id)) {
            isApplicable = true;
        }
        
        if (isApplicable) {
            let totalVal = 0;
            if (promo.type === 'discount_percentage') {
                totalVal = (price * (promo.discount_value / 100)) * qty;
            } else if (promo.type === 'discount_fixed') {
                totalVal = promo.is_multiple ? (promo.discount_value * qty) : promo.discount_value;
            }

            if (promo.max_discount > 0) {
                totalVal = Math.min(totalVal, Number(promo.max_discount));
            }

            if (promo.is_stackable) {
                stackableDiscountTotal += totalVal;
                if (!stackableId) stackableId = promo.id;
            } else {
                nonStackablePromos.push({ id: promo.id, value: totalVal });
            }
        }
    });

    // Pick best from non-stackable (Compare TOTAL value)
    let bestNonStackable = { id: null, value: 0 };
    nonStackablePromos.forEach(p => {
        if (p.value > bestNonStackable.value) {
            bestNonStackable = p;
        }
    });
    
    return { 
        discount: bestNonStackable.value + stackableDiscountTotal, 
        id: bestNonStackable.id || stackableId 
    };
}

function calculateItemPromotionDiscount(item, grossSubtotal) {
    const totalLineDiscount = getAppliedPromotion(item, grossSubtotal).discount;
    return totalLineDiscount / (item.qty || 1);
}

function itemPrice(item) {
    const gross = itemGrossPrice(item);
    const productDisc = itemProductDiscount(item);
    const promoLineDiscount = getAppliedPromotion(item, cartGrossSubtotal.value).discount;
    const unitPromoDiscount = promoLineDiscount / (item.qty || 1);
    
    return Math.max(0, gross - productDisc - unitPromoDiscount);
}

const cartGrossSubtotal = computed(() => {
    return cart.value.reduce(
        (sum, item) => sum + itemGrossPrice(item) * item.qty,
        0,
    );
});

const cartPromotionDiscount = computed(() => {
    const gross = cartGrossSubtotal.value;
    return cart.value.reduce((sum, item) => {
        const productDisc = itemProductDiscount(item);
        const promoDisc = calculateItemPromotionDiscount(item, gross);
        return sum + (productDisc + promoDisc) * item.qty;
    }, 0);
});

const cartSubtotal = computed(() => {
    return cartGrossSubtotal.value - cartPromotionDiscount.value;
});

const cartServiceCharge = computed(() => {
    return cart.value.reduce((sum, item) => {
        const subtotal = itemPrice(item) * item.qty;
        return sum + Math.floor((subtotal * (item.service_charge_rate || 0)) / 100);
    }, 0);
});

const cartTax = computed(() => {
    return cart.value.reduce((sum, item) => {
        const subtotal = itemPrice(item) * item.qty;
        return sum + Math.floor((subtotal * (item.tax_rate || 0)) / 100);
    }, 0);
});

const cartTotalBeforeRounding = computed(() => {
    return cartSubtotal.value + cartServiceCharge.value + cartTax.value;
});

const cartRounding = computed(() => {
    const total = cartTotalBeforeRounding.value;
    if (total <= 0) return 0;
    return Math.round((Math.ceil(total / 1000) * 1000 - total) * 100) / 100;
});

const cartTotal = computed(() => {
    return cartTotalBeforeRounding.value + cartRounding.value;
});

const totalCartQty = computed(() =>
    cart.value.reduce((sum, item) => sum + (item.qty || 0), 0),
);

function cartQty(productId) {
    return cart.value
        .filter((item) => item.id === productId)
        .reduce((sum, item) => sum + (item.qty || 0), 0);
}

const changeAmount = computed(() => {
    return (paidAmount.value || 0) - cartTotal.value;
});

const splitTotal = computed(() => {
    return (Number(splitCashAmount.value) || 0) + (Number(splitNonCashAmount.value) || 0);
});

const splitDiff = computed(() => {
    return splitTotal.value - cartTotal.value;
});

const effectiveChange = computed(() => {
    return paymentMethod.value === "split" ? splitDiff.value : changeAmount.value;
});

const canConfirmPayment = computed(() => {
    if (paymentMethod.value === "cash") return changeAmount.value >= 0;
    if (paymentMethod.value === "split") return splitDiff.value >= 0 && splitTotal.value > 0;
    return true;
});

function openPaymentModal() {
    mobileCartOpen.value = false;
    paidAmount.value = cartTotal.value;
    splitCashAmount.value = 0;
    splitNonCashAmount.value = cartTotal.value;
    showPayment.value = true;
}

function selectPaymentMethod(method) {
    paymentMethod.value = method;
    if (method === "cash" && !paidAmount.value) {
        paidAmount.value = cartTotal.value;
    } else if (method === "split" && splitTotal.value === 0) {
        splitCashAmount.value = 0;
        splitNonCashAmount.value = cartTotal.value;
    }
}

function fillSplitRemainingToNonCash() {
    splitNonCashAmount.value = Math.max(0, cartTotal.value - (Number(splitCashAmount.value) || 0));
}

function fillSplitHalf() {
    const half = Math.floor(cartTotal.value / 2);
    splitCashAmount.value = half;
    splitNonCashAmount.value = cartTotal.value - half;
}

// Dual Screen / Customer Display
let customerDisplayChannel = null;

function openCustomerDisplay() {
    const url = router.resolve({ name: "pos-display" }).href;
    window.open(url, "RestokuCustomerDisplay", "width=1280,height=720");
}

function syncToCustomerDisplay() {
    if (customerDisplayChannel) {
        customerDisplayChannel.postMessage(
            JSON.parse(
                JSON.stringify({
                    type: "update_cart",
                    data: {
                        cart: cart.value,
                        subtotal: cartSubtotal.value,
                        tax: cartTax.value,
                        serviceCharge: cartServiceCharge.value,
                        total: cartTotal.value,
                    },
                }),
            ),
        );
    }
}

// Watch for cart changes to sync
watch(cart, syncToCustomerDisplay, { deep: true });
watch(cartTotal, syncToCustomerDisplay);

watch(showPayment, (val) => {
    if (val) {
        // Generate fresh UUID setiap kali modal dibuka — key baru = percobaan bayar baru
        idempotencyKey.value = uuidv4();
        if (customerDisplayChannel) {
            customerDisplayChannel.postMessage({ type: "payment_start" });
        }
    }
});

function updateTime() {
    const now = new Date();
    currentTime.value = now.toLocaleTimeString("id-ID", {
        hour: "2-digit",
        minute: "2-digit",
    });
    currentDate.value = now.toLocaleDateString("id-ID", {
        weekday: "long",
        day: "numeric",
        month: "long",
        year: "numeric",
    });
}

function addToCart(product) {
    const existing = cart.value.find((item) => item.id === product.id);
    if (existing) {
        existing.qty += 1;
    } else {
        cart.value.push({ ...product, qty: 1 });
    }
}

function decreaseQty(item) {
    const existing = cart.value.find((i) => i.id === item.id);
    if (existing) {
        if (existing.qty > 1) {
            existing.qty -= 1;
        } else {
            cart.value = cart.value.filter((i) => i.id !== item.id);
        }
    }
}

function removeFromCart(item) {
    cart.value = cart.value.filter((i) => i !== item);
}

function promptPendingOrder() {
    qrTokenInput.value = "";
    showQrTokenDialog.value = true;
}

async function submitQrToken() {
    const token = qrTokenInput.value.trim();
    if (!token) return;
    showQrTokenDialog.value = false;
    await loadPendingOrder(token);
}

async function loadPendingOrder(token) {
    loading.value = true;
    try {
        const response = await orderApi.fetchPending(token);
        const pendingOrder = response.data.data;

        for (const item of pendingOrder.items) {
            const cartItem = {
                ...item,
                id: item.id,
                qty: item.qty,
                notes: item.notes || ""
            };

            const existing = cart.value.find((i) => i.id === cartItem.id);

            if (existing && existing.notes === cartItem.notes) {
                existing.qty += cartItem.qty;
            } else {
                cart.value.push(cartItem);
            }
        }

        pendingOrderToken.value = token;

        if (pendingOrder.table_number) {
            tableNumber.value = pendingOrder.table_number;
        }

        if (pendingOrder.customer_name) {
            customerName.value = pendingOrder.customer_name;
        }

        toast.add({
            severity: "success",
            summary: "Order Dimuat",
            detail: `Pesanan dari ${pendingOrder.customer_name || "Pelanggan"} berhasil dimuat.`,
            life: 3000,
        });
    } catch (error) {
        console.error("QR Load Error:", error);
        toast.add({
            severity: "error",
            summary: "Gagal",
            detail: "Token tidak valid atau pesanan sudah diproses.",
            life: 3000,
        });
    } finally {
        loading.value = false;
    }
}

function editItemNote(item) {
    noteTargetItem.value = item;
    noteInput.value = item.notes || "";
    showNoteDialog.value = true;
}

function saveItemNote() {
    if (noteTargetItem.value) {
        noteTargetItem.value.notes = noteInput.value.trim();
    }
    showNoteDialog.value = false;
    noteTargetItem.value = null;
}

async function checkout() {
    if (cart.value.length === 0) return;
    if (!accountId.value) {
        toast.add({
            severity: "warn",
            summary: "Peringatan",
            detail: "Pilih rekening kas.",
            life: 3000,
        });
        return;
    }

    saving.value = true;

    const payload = {
        idempotency_key: idempotencyKey.value,
        pending_order_token: pendingOrderToken.value || null,
        customer_id: selectedCustomer.value?.id || null,
        customer_name: selectedCustomer.value?.name || customerName.value || null,
        account_id: accountId.value,
        table_number: tableNumber.value,
        order_type: orderType.value,
        items: cart.value.map((item) => {
            const gross = itemGrossPrice(item);
            const productDisc = itemProductDiscount(item);
            const promo = getAppliedPromotion(item, cartGrossSubtotal.value);
            return {
                product_id: item.id,
                quantity: item.qty,
                price: gross,
                discount_amount: (productDisc * item.qty) + promo.discount,
                promotion_id: promo.id,
                notes: item.notes || "",
            };
        }),
        paid_amount:
            paymentMethod.value === "cash"
                ? paidAmount.value
                : paymentMethod.value === "split"
                  ? splitTotal.value
                  : cartTotal.value,
        cash_amount: paymentMethod.value === "split" ? Number(splitCashAmount.value) || 0 : undefined,
        non_cash_amount: paymentMethod.value === "split" ? Number(splitNonCashAmount.value) || 0 : undefined,
        payment_method: paymentMethod.value,
        notes: "",
    };

    try {
        if (isOnline.value) {
            const res = await orderApi.create(payload);
            lastOrder.value = res.data.data;

            toast.add({
                severity: "success",
                summary: "Berhasil",
                detail: "Pesanan berhasil disimpan.",
                life: 3000,
            });
            showPayment.value = false;
            clearCart();
            showReceipt.value = true;
            if (customerDisplayChannel) {
                customerDisplayChannel.postMessage({
                    type: "payment_success",
                    data: {
                        orderNumber: lastOrder.value?.order_number,
                        total: lastOrder.value?.total_amount,
                        change: lastOrder.value?.change_amount,
                    },
                });
            }
        } else {
            // Offline Flow
            await saveOrderOffline(payload, currentTenantId.value);
            await updatePendingSyncCount();

            toast.add({
                severity: "info",
                summary: "Offline",
                detail: "Pesanan disimpan lokal & akan disinkronkan saat online.",
                life: 5000,
            });
            showPayment.value = false;
            clearCart();
        }
    } catch (error) {
        console.error("Checkout Error:", error);
        toast.add({
            severity: "error",
            summary: "Gagal",
            detail:
                error.response?.data?.message ||
                "Terjadi kesalahan saat memproses pesanan.",
            life: 5000,
        });
    } finally {
        saving.value = false;
    }
}

async function updatePendingSyncCount() {
    const pending = await getPendingOrders(currentTenantId.value);
    pendingSyncCount.value = pending.length;
}

async function syncOfflineOrders() {
    if (!isOnline.value || isSyncing.value) return;

    const pending = await getPendingOrders(currentTenantId.value);
    if (pending.length === 0) return;

    isSyncing.value = true;
    let failedCount = 0;

    for (const order of pending) {
        try {
            const { id: localId, synced, sync_error, tenant_id, created_at, ...orderPayload } = order;
            await orderApi.create(orderPayload);
            await markOrderSynced(localId);
        } catch (error) {
            console.error(`Failed to sync order #${order.id}:`, error);
            const status = error.response?.status;
            const message = error.response?.data?.message || "Gagal sinkronisasi";

            if (status === 422) {
                failedCount++;
                await markOrderFailed(order.id, message);
                toast.add({
                    severity: "error",
                    summary: `Order Offline #${order.id} Ditolak`,
                    detail: message,
                    life: 6000,
                });
            }
            // Untuk 409/5xx/network error, biarkan tetap synced=0 agar dicoba ulang otomatis
        }
    }

    await updatePendingSyncCount();
    isSyncing.value = false;

    if (pendingSyncCount.value === 0 && failedCount === 0) {
        toast.add({
            severity: "success",
            summary: "Sync Berhasil",
            detail: "Semua data offline telah tersinkronisasi.",
            life: 3000,
        });
    }
}

function clearCart() {
    cart.value = [];
    selectedCustomer.value = null;
    customerName.value = "";
    tableNumber.value = "";
    pendingOrderToken.value = null;
    paidAmount.value = 0;
    splitCashAmount.value = 0;
    splitNonCashAmount.value = 0;
    paymentMethod.value = "cash";
    orderType.value = "regular";
    mobileCartOpen.value = false;
}

function resetPOS() {
    clearCart();
    showReceipt.value = false;
    lastOrder.value = null;
    if (customerDisplayChannel) {
        customerDisplayChannel.postMessage({ type: "reset" });
    }
}

async function quickAddCustomer() {
    if (!newCustomer.value.name) return;
    savingCustomer.value = true;
    try {
        const response = await customerApi.create(newCustomer.value);
        const created = response?.data?.data;
        customers.value.unshift(created);
        selectedCustomer.value = created;
        showAddCustomer.value = false;
        newCustomer.value = { name: "", phone: "" };
        toast.add({
            severity: "success",
            summary: "Customer Added",
            life: 2000,
        });
    } catch (error) {
        toast.add({
            severity: "error",
            summary: "Error",
            detail: "Failed to add customer",
            life: 3000,
        });
    } finally {
        savingCustomer.value = false;
    }
}

function printReceipt() {
    window.print();
}

function sendWhatsApp() {
    if (!lastOrder.value) return;
    let text = `Terima kasih telah berbelanja di ${tenant.value.name || 'Restoku'}!\n\n`;
    text += `No. Pesanan: ${lastOrder.value.order_number}\n`;
    text += `--------------------------------\n`;
    lastOrder.value.items.forEach((item) => {
        text += `${item.quantity}x ${item.product_name || item.product?.name} - Rp ${money(item.subtotal)}\n`;
    });
    text += `--------------------------------\n`;
    text += `Total: Rp ${money(lastOrder.value.total_amount)}\n`;
    text += `Pembayaran (${lastOrder.value.payment_method}): Rp ${money(lastOrder.value.paid_amount)}\n`;
    if (lastOrder.value.payment_method === "cash") {
        text += `Kembalian: Rp ${money(lastOrder.value.change_amount)}\n`;
    }

    const url = `https://wa.me/?text=${encodeURIComponent(text)}`;
    window.open(url, "_blank");
}

async function bootstrap() {
    try {
        if (isOnline.value) {
            const [categoryRes, accountRes, customerRes, allProductsRes, promotionRes] =
                await Promise.all([
                    categoryApi.getAll(),
                    financeApi.getAccounts(),
                    customerApi.getAll(),
                    productApi.getAll({ per_page: 1000, is_active: 1 }), // Ambil banyak untuk cache
                    promotionApi.getAll({ is_active: 1 }),
                ]);

            categories.value = categoryRes?.data?.data || [];
            accounts.value = accountRes?.data?.data || [];
            customers.value = customerRes?.data?.data || [];
            promotions.value = promotionRes?.data?.data || [];

            // Sync ke IndexedDB
            await syncCategoriesToLocal(categories.value);
            if (allProductsRes?.data?.data?.data) {
                await syncProductsToLocal(allProductsRes.data.data.data);
            }
        } else {
            // Load dari IndexedDB
            categories.value = await db.categories.toArray();
            // Customers & Accounts mungkin belum di-cache secara masif, tapi idealnya iya.
            toast.add({
                severity: "info",
                summary: "Mode Offline",
                detail: "Menggunakan data lokal.",
                life: 3000,
            });
        }

        accountId.value = accounts.value[0]?.id || null;
        await loadProducts();
        await updatePendingSyncCount();

        // Check active shift
        if (isOnline.value) {
            const shiftRes = await shiftApi.getCurrent();
            activeShift.value = shiftRes?.data?.data || null;
            if (!activeShift.value || activeShift.value.is_expired) {
                showShiftNotice.value = true;
            }
        }
    } catch (error) {
        console.error("Bootstrap Error:", error);
    }
}

function handleOnline() {
    isOnline.value = true;
    toast.add({
        severity: "success",
        summary: "Online",
        detail: "Koneksi internet terhubung kembali.",
        life: 3000,
    });
    syncOfflineOrders();
}

function handleOffline() {
    isOnline.value = false;
    toast.add({
        severity: "warn",
        summary: "Offline",
        detail: "Koneksi internet terputus. Bekerja dalam mode offline.",
        life: 5000,
    });
}

onMounted(() => {
    bootstrap();
    updateTime();
    timer = setInterval(updateTime, 60000);

    window.addEventListener("online", handleOnline);
    window.addEventListener("offline", handleOffline);

    // Auto sync check every 30s if online
    syncTimer = setInterval(() => {
        if (isOnline.value && pendingSyncCount.value > 0) {
            syncOfflineOrders();
        }
    }, 30000);

    // Initialize customer display channel
    customerDisplayChannel = new BroadcastChannel("pos_customer_display");
    customerDisplayChannel.onmessage = (event) => {
        if (event.data.type === "request_sync") {
            syncToCustomerDisplay();
        }
    };

    // Listen for real-time orders/payments
    if (echo && currentTenantId.value) {
        echo.private(`tenant.${currentTenantId.value}`).listen(
            "OrderCreated",
            (e) => {
                toast.add({
                    severity: "info",
                    summary: "Pesanan Baru",
                    detail: `Pesanan ${e.order_number} sebesar Rp ${money(e.total_amount)} telah berhasil diproses.`,
                    life: 5000,
                });
                // Refresh products to update stock levels
                loadProducts();
            },
        );
    }
});

onUnmounted(() => {
    if (timer) clearInterval(timer);
    if (syncTimer) clearInterval(syncTimer);
    if (searchTimer) clearTimeout(searchTimer);
    window.removeEventListener("online", handleOnline);
    window.removeEventListener("offline", handleOffline);

    if (customerDisplayChannel) customerDisplayChannel.close();
    if (echo && currentTenantId.value) {
        echo.leave(`tenant.${currentTenantId.value}`);
    }
});
</script>

<style>
@media print {
    body * {
        visibility: hidden;
    }

    #printable-receipt,
    #printable-receipt * {
        visibility: visible;
    }

    #printable-receipt {
        display: block !important;
        position: absolute;
        left: 0;
        top: 0;
        width: 300px;
        margin: 0;
        padding: 10px;
    }
}

.print-block {
    display: none;
}

/* Hide scrollbar for Chrome, Safari and Opera */
.no-scrollbar::-webkit-scrollbar {
    display: none;
}

/* Hide scrollbar for IE, Edge and Firefox */
.no-scrollbar {
    -ms-overflow-style: none;
    scrollbar-width: none;
}
</style>

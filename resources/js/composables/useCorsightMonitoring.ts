import { corsightData } from '@/routes/admin/dashboard';
import {
    CctvTimeRange,
    CorsightDemographics,
    CorsightDeviceOption,
    CorsightDwellTime,
    CorsightFootTraffic,
    CorsightPeopleCount,
    CorsightRecentLog,
    CorsightRoom,
} from '@/types';
import axios from 'axios';
import { computed, ref, watch } from 'vue';

// Set the "Live" badge to Disconnected once the newest record (server
// last_updated) is older than this — quiet periods and stale data both age it.
const LIVE_MAX_AGE_MS = 60_000;
const LIVE_TICK_MS = 15_000;

const EMPTY_KPI: CorsightPeopleCount = { entered: 0, exited: 0, occupancy: 0, active_cameras: 0, total_cameras: 0 };
const EMPTY_DEMOGRAPHICS: CorsightDemographics = { total: 0, gender: { female: 0, male: 0, unknown: 0 }, age: [] };
const EMPTY_FOOT_TRAFFIC: CorsightFootTraffic = { daily: false, entered: {}, exited: {} };

export type CorsightMonitoring = ReturnType<typeof useCorsightMonitoring>;

export function useCorsightMonitoring() {
    // Server-computed aggregates — the counting is done in the database, so
    // these stay exact (no limit) regardless of how many sessions exist.
    const kpi = ref<CorsightPeopleCount>({ ...EMPTY_KPI });
    const demographics = ref<CorsightDemographics>({ ...EMPTY_DEMOGRAPHICS, age: [] });
    const footTraffic = ref<CorsightFootTraffic>({ ...EMPTY_FOOT_TRAFFIC, entered: {}, exited: {} });
    const dwellItems = ref<CorsightDwellTime[]>([]);
    const dwellAverage = ref(0);

    // Filter option lists (all rooms / cameras, unfiltered).
    const rooms = ref<CorsightRoom[]>([]);
    const devices = ref<CorsightDeviceOption[]>([]);

    const isLoading = ref(false);
    const lastUpdated = ref<string | null>(null);

    // Recent events — a single page at a time; the panel scrolls for more.
    const recentEvents = ref<CorsightRecentLog[]>([]);
    const eventsTotal = ref(0);
    const eventsPage = ref(1);
    const eventsHasMore = ref(false);
    const isLoadingMore = ref(false);

    // Toolbar filters — all applied server-side now.
    const selectedLocation = ref<string[]>([]);
    const selectedDevices = ref<string[]>([]);
    const selectedRange = ref<CctvTimeRange>('today');

    // A ticking clock so isLive re-evaluates without a new fetch.
    const now = ref(Date.now());
    let liveTicker: ReturnType<typeof setInterval> | null = null;

    // "Live" requires actual data: an empty window (no sessions) or a fetch
    // older than LIVE_MAX_AGE_MS both read as disconnected.
    const isLive = computed(() => {
        if (eventsTotal.value === 0) return false;
        if (!lastUpdated.value) return false;
        return now.value - new Date(lastUpdated.value).getTime() <= LIVE_MAX_AGE_MS;
    });

    const startLiveTicker = () => {
        if (liveTicker) return;
        liveTicker = setInterval(() => {
            now.value = Date.now();
        }, LIVE_TICK_MS);
    };

    const stopLiveTicker = () => {
        if (!liveTicker) return;
        clearInterval(liveTicker);
        liveTicker = null;
    };

    const filterParams = () => ({
        range: selectedRange.value,
        location: selectedLocation.value,
        device: selectedDevices.value,
    });

    // Fetch the aggregates + the first events page (resets the list).
    const fetchDashboard = async (options?: { silent?: boolean }) => {
        const silent = options?.silent ?? false;

        if (!silent) {
            isLoading.value = true;
        }

        try {
            const { data } = await axios.get(corsightData.url({ query: { ...filterParams(), page: 1 } }));

            // Fall back to empty shapes so a stale/malformed payload can never
            // push `undefined` into a ref and crash the panels' `.length` reads.
            kpi.value = data.kpi ?? { ...EMPTY_KPI };
            demographics.value = data.demographics ?? { ...EMPTY_DEMOGRAPHICS, age: [] };
            footTraffic.value = data.foot_traffic ?? { ...EMPTY_FOOT_TRAFFIC, entered: {}, exited: {} };
            dwellItems.value = data.dwell?.items ?? [];
            dwellAverage.value = data.dwell?.average ?? 0;
            rooms.value = data.rooms ?? [];
            devices.value = data.devices ?? [];
            lastUpdated.value = data.last_updated ?? null;

            recentEvents.value = data.recent_events?.items ?? [];
            eventsTotal.value = data.recent_events?.total ?? 0;
            eventsPage.value = data.recent_events?.page ?? 1;
            eventsHasMore.value = data.recent_events?.has_more ?? false;
        } finally {
            if (!silent) {
                isLoading.value = false;
            }
        }
    };

    // Append the next events page (infinite scroll).
    const loadMoreEvents = async () => {
        if (isLoadingMore.value || !eventsHasMore.value) return;

        isLoadingMore.value = true;

        try {
            const { data } = await axios.get(corsightData.url({ query: { ...filterParams(), page: eventsPage.value + 1 } }));

            recentEvents.value = [...recentEvents.value, ...(data.recent_events?.items ?? [])];
            eventsPage.value = data.recent_events?.page ?? eventsPage.value;
            eventsHasMore.value = data.recent_events?.has_more ?? false;
        } finally {
            isLoadingMore.value = false;
        }
    };

    // Any filter change re-fetches the aggregates + the first events page.
    watch([selectedRange, selectedLocation, selectedDevices], () => {
        fetchDashboard();
    });

    return {
        rooms,
        devices,
        kpi,
        demographics,
        footTraffic,
        dwellItems,
        dwellAverage,
        recentEvents,
        eventsTotal,
        eventsHasMore,
        isLoading,
        isLoadingMore,
        lastUpdated,
        selectedLocation,
        selectedDevices,
        selectedRange,
        isLive,
        startLiveTicker,
        stopLiveTicker,
        fetchDashboard,
        loadMoreEvents,
    };
}

<script setup lang="ts">
import { LineChart } from '@/components/shared/charts';
import { SpinnerIcon } from '@/components/shared/icons/spinner-icon';
import { StateEmpty } from '@/components/shared/states';
import { Card } from '@/components/ui/card';
import { CctvTimeRange, CorsightFootTraffic } from '@/types';
import { Icon } from '@iconify/vue';
import dayjs from 'dayjs';
import timezone from 'dayjs/plugin/timezone';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

dayjs.extend(timezone);

const props = withDefaults(
    defineProps<{
        data: CorsightFootTraffic;
        isLoading: boolean;
        range?: CctvTimeRange;
    }>(),
    {
        range: 'today',
    },
);

const { t } = useI18n();

// The server returns entered/exited counts bucketed by hour (today) or calendar
// day (7/30d); the labels are built here.
const seriesData = computed(() => {
    if (!props.data.daily) {
        const entered = Array<number>(24).fill(0);
        const exited = Array<number>(24).fill(0);

        for (let hour = 0; hour < 24; hour++) {
            const key = String(hour).padStart(2, '0');
            entered[hour] = props.data.entered[key] ?? 0;
            exited[hour] = props.data.exited[key] ?? 0;
        }

        const labels = Array.from({ length: 24 }, (_, hour) => `${String(hour).padStart(2, '0')}:00`);
        const toPoints = (counts: number[]) => labels.map((label, index) => [label, counts[index]]);

        return { daily: false, entered: toPoints(entered), exited: toPoints(exited) };
    }

    const dayCount = props.range === 'last_7_days' ? 7 : 30;
    const days = Array.from({ length: dayCount }, (_, index) => {
        const day = dayjs()
            .tz('Asia/Manila')
            .subtract(dayCount - 1 - index, 'day');
        const key = day.format('YYYY-MM-DD');

        return { label: day.format('MMM D'), entered: props.data.entered[key] ?? 0, exited: props.data.exited[key] ?? 0 };
    });

    return {
        daily: true,
        entered: days.map((day) => [day.label, day.entered]),
        exited: days.map((day) => [day.label, day.exited]),
    };
});

const hasData = computed(
    () => Object.values(props.data.entered).some((count) => count > 0) || Object.values(props.data.exited).some((count) => count > 0),
);

const busiest = computed(() => {
    let max = 0;
    let label: string | null = null;
    seriesData.value.entered.forEach(([name, count]) => {
        if (count > max) {
            max = count;
            label = name;
        }
    });
    return max > 0 ? label : null;
});

const chartSeries = computed(() => [
    { name: t('page.admin_dashboard.cctv.label.entered_badge'), color: '#2d98a4', data: seriesData.value.entered },
    { name: t('page.admin_dashboard.cctv.label.exited_badge'), color: '#d47b25', data: seriesData.value.exited },
]);

const chartOption = computed(() => ({
    type: 'area',
    xAxisConfig: {
        axisLabel: {
            // Explicit identity formatter — v-chart merges options between
            // range switches, so a stale formatter from the previous mode
            // would otherwise leak into this one.
            formatter: (value: string) => value,
            interval: seriesData.value.daily ? (props.range === 'last_30_days' ? 'auto' : 0) : 2,
        },
    },
    yAxisConfig: {
        splitNumber: 4,
    },
    legendConfig: {
        icon: 'circle',
        itemWidth: 8,
        itemHeight: 8,
        right: 0,
        top: 0,
        bottom: 'auto',
    },
    seriesConfig: {
        smooth: true,
        showSymbol: false,
        lineStyle: { width: 2 },
    },
    extras: {
        grid: {
            left: 8,
            right: 8,
            top: 28,
            bottom: 4,
            containLabel: true,
        },
    },
}));
</script>

<template>
    <Card class="flex h-full flex-col gap-2 p-4">
        <div class="flex w-full flex-col">
            <span class="fluid-text-sm-base text-primary-text font-bold">{{ $t('page.admin_dashboard.cctv.header.foot_traffic') }}</span>
            <span class="fluid-text-xs-sm text-secondary-text font-semibold">{{ $t('page.admin_dashboard.cctv.header.foot_traffic_subtitle') }}</span>
        </div>

        <template v-if="isLoading">
            <div class="flex h-full items-center justify-center">
                <SpinnerIcon />
            </div>
        </template>
        <template v-else>
            <template v-if="hasData">
                <div class="min-h-0 flex-1">
                    <LineChart :option="chartOption" :series="chartSeries" />
                </div>
                <div v-if="busiest" class="text-secondary-text flex items-center gap-1 text-xs font-semibold">
                    <Icon :icon="seriesData.daily ? 'lucide:calendar' : 'lucide:clock'" class="size-3.5" />
                    {{
                        $t(seriesData.daily ? 'page.admin_dashboard.cctv.label.busiest_day' : 'page.admin_dashboard.cctv.label.busiest_hour', {
                            time: busiest,
                        })
                    }}
                </div>
            </template>
            <div v-else class="flex flex-1 items-center justify-center">
                <StateEmpty label="page.admin_dashboard.cctv.label.no_logs" />
            </div>
        </template>
    </Card>
</template>

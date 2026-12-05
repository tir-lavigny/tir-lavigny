import { ref } from 'vue';

const open = ref(false);

export function useGuideSearch() {
    return {
        open,
        openSearch: () => {
            open.value = true;
        },
        closeSearch: () => {
            open.value = false;
        },
    };
}

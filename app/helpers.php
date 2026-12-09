<?php

if (! function_exists('searchArray')) {
    /**
     * Searches for a specific value in a nested array.
     *
     * @param  string|array  $needle  The key, or keys, to search for in the array.
     * @param  array  $haystack  The array to search through.
     * @return mixed The found value if it exists, otherwise null.
     */
    function searchArray(string|array $needle, array $haystack): mixed
    {
        $result = null;
        if (is_array($needle)) {
            foreach ($needle as $n) {
                $result = quickSearch($n, $haystack);
                if ($result !== null) {
                    break;
                }
            }
        } else {
            $result = quickSearch($needle, $haystack);
        }

        return $result;
    }
}

if (! function_exists('quickSearch')) {
    function quickSearch(string $needle, array $haystack): mixed
    {
        foreach ($haystack as $key => $value) {
            if ($key === $needle && ! empty($haystack[$key])) {
                return $haystack[$key];
            } elseif (is_array($haystack[$key])) {
                $result = quickSearch($needle, $haystack[$key]);
                if ($result !== null) {
                    return $result;
                }
            }
        }

        return null;
    }
}

if (! function_exists('removeNullValueFromArray')) {
    function removeNullValueFromArray(array $array): array
    {
        $newArray = [];
        foreach ($array as $key => $value) {
            if (is_array($value)) {
                $newArray[$key] = removeNullValueFromArray($value);
            } else {
                if ($value == null) {
                    unset($array[$key]);
                } else {
                    if (is_numeric($key)) {
                        $newArray[] = $value;
                    } else {
                        $newArray[$key] = $value;
                    }
                }
            }
        }

        return $newArray;
    }
}

package com.mitv.player

/**
 * Búsqueda tolerante: sin acentos, sin etiquetas como «4K», «LAT» o el año,
 * y acepta pequeños errores de escritura («andy mac» encuentra «Andi Mack»).
 */
object SearchMatcher {

    private val noise = setOf(
        "4k", "uhd", "fhd", "hd", "sd", "hevc", "x265", "lat", "latino", "cast", "castellano",
        "esp", "es", "sub", "subt", "subtitulado", "dual", "multi", "en", "eng", "mx", "vip", "the",
        "el", "la", "los", "las", "de", "del", "un", "una",
    )

    /** Palabras limpias de un título o de lo que se escribió. */
    fun tokens(text: String): List<String> =
        Ui.normalize(text)
            .replace(Regex("\\(\\d{4}\\)|\\[[^\\]]*\\]"), " ")
            .replace(Regex("[^a-z0-9]+"), " ")
            .trim()
            .split(' ')
            .filter { it.isNotBlank() && it !in noise && !(it.length == 4 && it.toIntOrNull() in 1900..2099) }

    class Prepared(val tokens: List<String>) {
        val joined = tokens.joinToString(" ")
        val compact = tokens.joinToString("")
    }

    fun prepare(title: String) = Prepared(tokens(title))

    /** Solo coincidencias directas (rápido): 0 si no coincide así. */
    fun quickScore(query: List<String>, q: String, qCompact: String, item: Prepared): Int {
        if (item.tokens.isEmpty()) return 0
        if (item.joined == q) return 1000
        if (item.joined.startsWith(q)) return 900
        if (query.all { qt -> item.tokens.any { it.startsWith(qt) } }) return 800
        if (item.joined.contains(q) || item.compact.contains(qCompact)) return 700
        return 0
    }

    /** Coincidencia con errores de escritura (más lento): solo se usa si lo directo da pocos resultados. */
    fun fuzzyScore(query: List<String>, item: Prepared): Int {
        if (item.tokens.isEmpty()) return 0
        var total = 0
        for (qt in query) {
            var best = 0
            for (t in item.tokens) {
                // Filtro barato antes de calcular la distancia: misma primera letra y largo parecido.
                if (t.isEmpty() || t[0] != qt[0] || kotlin.math.abs(t.length - qt.length) > 3 && !t.startsWith(qt)) continue
                val s = tokenSimilarity(qt, t)
                if (s > best) best = s
                if (best == 100) break
            }
            if (best == 0) return 0
            total += best
        }
        return 300 + total / query.size
    }

    /** Puntuación de qué tan bien coincide; 0 = no coincide. */
    fun score(query: List<String>, item: Prepared): Int {
        if (query.isEmpty() || item.tokens.isEmpty()) return 0
        val q = query.joinToString(" ")
        val qCompact = query.joinToString("")
        if (item.joined == q) return 1000
        if (item.joined.startsWith(q)) return 900
        if (query.all { qt -> item.tokens.any { it.startsWith(qt) } }) return 800
        if (item.joined.contains(q) || item.compact.contains(qCompact)) return 700
        // Con errores de escritura: cada palabra buscada se parece a alguna palabra del título.
        var total = 0
        for (qt in query) {
            val best = item.tokens.maxOf { tokenSimilarity(qt, it) }
            if (best == 0) return 0
            total += best
        }
        return 300 + total / query.size
    }

    private fun tokenSimilarity(q: String, t: String): Int {
        if (t.startsWith(q)) return 100
        val allowed = when {
            q.length <= 3 -> 0
            q.length <= 6 -> 1
            else -> 2
        }
        if (allowed == 0) return 0
        // Compara con la palabra completa y con su inicio del mismo largo (para palabras a medio escribir).
        val d = minOf(distance(q, t), distance(q, t.take(q.length)))
        return if (d <= allowed) 90 - d * 20 else 0
    }

    /** Distancia de edición (Levenshtein). */
    private fun distance(a: String, b: String): Int {
        if (a == b) return 0
        if (a.isEmpty()) return b.length
        if (b.isEmpty()) return a.length
        var prev = IntArray(b.length + 1) { it }
        var cur = IntArray(b.length + 1)
        for (i in 1..a.length) {
            cur[0] = i
            for (j in 1..b.length) {
                val cost = if (a[i - 1] == b[j - 1]) 0 else 1
                cur[j] = minOf(prev[j] + 1, cur[j - 1] + 1, prev[j - 1] + cost)
            }
            val tmp = prev
            prev = cur
            cur = tmp
        }
        return prev[b.length]
    }
}

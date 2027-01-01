package com.mitv.player

import android.os.Bundle
import android.view.View
import android.widget.TextView
import androidx.appcompat.app.AppCompatActivity
import androidx.lifecycle.lifecycleScope
import androidx.recyclerview.widget.GridLayoutManager
import androidx.recyclerview.widget.RecyclerView
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext

/** «Ver todo»: la sección completa de una fila en cuadrícula. */
class GridActivity : AppCompatActivity() {

    companion object {
        /** La fila que se va a abrir (se pasa así porque puede tener miles de títulos). */
        var pending: Row? = null
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        val profile = Profiles.byId(this, intent.getStringExtra(Nav.EXTRA_PROFILE))
        val source = pending
        if (profile == null || source == null) {
            finish()
            return
        }
        setContentView(R.layout.activity_grid)
        val title = findViewById<TextView>(R.id.title)
        val count = findViewById<TextView>(R.id.count)
        val grid = findViewById<RecyclerView>(R.id.grid)
        val loading = findViewById<View>(R.id.loading)
        title.text = source.title
        grid.layoutManager = GridLayoutManager(this, if (source.wide) 3 else 6)
        grid.itemAnimator = null
        val gap = (20 * resources.displayMetrics.density).toInt()
        grid.addItemDecoration(object : RecyclerView.ItemDecoration() {
            override fun getItemOffsets(
                outRect: android.graphics.Rect, view: View, parent: RecyclerView, state: RecyclerView.State,
            ) {
                outRect.bottom = gap
            }
        })

        val store = ProfileStore(this, profile.id)
        val sortBar = findViewById<android.widget.LinearLayout>(R.id.sortBar)
        var original: List<Card> = emptyList()
        val buttons = ArrayList<TextView>()

        fun sorted(mode: Int, list: List<Card>): List<Card> = when (mode) {
            1 -> list.sortedByDescending { c ->
                when (c.kind) {
                    Kind.MOVIE -> Catalog.movieById[c.id]?.added ?: 0L
                    Kind.SERIES -> Catalog.seriesById[c.id]?.updated ?: 0L
                    else -> 0L
                }
            }
            2 -> list.sortedBy { Ui.normalize(it.title).trim() }
            3 -> list.sortedByDescending { c ->
                when (c.kind) {
                    Kind.MOVIE -> Catalog.movieById[c.id]?.rating ?: 0.0
                    Kind.SERIES -> Catalog.seriesById[c.id]?.rating ?: 0.0
                    else -> 0.0
                }
            }
            else -> list
        }

        fun show(mode: Int, focusGrid: Boolean) {
            buttons.forEachIndexed { i, b -> b.isSelected = i == mode }
            lifecycleScope.launch {
                val cards = withContext(Dispatchers.Default) { sorted(mode, original) }
                val row = Row(source.title, cards, source.wide)
                grid.adapter = CardAdapter(
                    row,
                    onClick = { r, i -> Nav.open(this@GridActivity, profile, r, i) },
                    store = store,
                )
                grid.scrollToPosition(0)
                if (focusGrid) grid.post { grid.layoutManager?.findViewByPosition(0)?.requestFocus() }
            }
        }

        lifecycleScope.launch {
            original = withContext(Dispatchers.Default) {
                (source.all?.invoke() ?: source.cards).filter { !it.more }
            }
            loading.visibility = View.GONE
            count.text = "${original.size} títulos"
            // El orden solo aplica a películas y series.
            val sortable = original.any { it.kind == Kind.MOVIE || it.kind == Kind.SERIES }
            if (sortable) {
                val inf = layoutInflater
                listOf("Como vienen", "Más recientes", "A – Z", "Mejor calificadas").forEachIndexed { i, label ->
                    val b = inf.inflate(R.layout.item_season, sortBar, false) as TextView
                    b.text = label
                    b.setOnClickListener { show(i, focusGrid = false) }
                    sortBar.addView(b)
                    buttons += b
                }
            } else {
                sortBar.visibility = View.GONE
            }
            show(0, focusGrid = true)
        }
    }
}

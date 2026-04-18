# Optimization Algorithms

12 multi-objective metaheuristics, all implemented in pure PHP under
`algorithms/`. Each one inherits from `BaseEvolutionary` and implements the
`AlgorithmInterface::run(Problem, ?callable $tick)` contract.

The optimization problem is identical for all 12:

- **Decision variables**: per element, a material index (discrete) and a
  thickness in mm (continuous). All variables are stored as floats; the
  material part is rounded to a valid index when decoded for evaluation.
- **Objectives** (both minimised): total embodied carbon (kg CO₂e), total
  material cost (USD).
- **Bounds**: `material_idx ∈ [0, |allowed_for_type|−1]`,
  `thickness ∈ [building_codes.min, building_codes.max]` per element type.

## 1. NSGA-II — Deb et al. 2002

Industry baseline. Fast non-dominated sorting + crowding-distance selection
over the combined parent + offspring pool of size 2N.

Reference: K. Deb et al., "A fast and elitist multiobjective genetic
algorithm: NSGA-II," *IEEE Trans. Evol. Comput.*, 6(2):182-197, 2002.

## 2. NSGA-III — Deb & Jain 2014

Reference-direction-based truncation on the cut-off front. For 2 objectives
the Das-Dennis structured weights produce evenly spaced reference points;
niche association picks under-represented references first, breaking ties on
perpendicular distance. Better than NSGA-II once you scale beyond 2-3 objectives.

Reference: K. Deb and H. Jain, "An Evolutionary Many-Objective Optimization
Algorithm Using Reference-Point-Based Nondominated Sorting Approach,"
*IEEE Trans. Evol. Comput.*, 18(4):577-601, 2014.

## 3. MOPSO — Coello & Lechuga 2002

Particle swarm with bounded external Pareto archive. Leaders are sampled from
the least-crowded portion of the archive. Inertia weight `w` decays linearly
from 0.9 → 0.4; `c1 = c2 = 2.0`. Velocity clamped to ±20% of variable range.

Reference: C. A. Coello Coello and M. S. Lechuga, "MOPSO: a proposal for
multiple objective particle swarm optimization," *CEC 2002*.

## 4. MOEA/D — Zhang & Li 2007

Decomposition into N scalar subproblems via uniform weight vectors on the
simplex. Each subproblem's neighbourhood B(i) holds the T = ⌈0.20 N⌉ closest
weight vectors. Tchebycheff scalarisation:
`g_te(x | w, z*) = max_k ( w_k * |f_k(x) − z*_k| )`. For each subproblem i,
two parents from B(i) produce a child y; if y improves any neighbour j on
its Tchebycheff value, y replaces x_j (capped at 2 replacements per child to
prevent collapse).

Reference: Q. Zhang and H. Li, "MOEA/D: A Multiobjective Evolutionary
Algorithm Based on Decomposition," *IEEE Trans. Evol. Comput.*, 11(6):
712-731, 2007.

## 5. MODE — Multi-objective Differential Evolution

DE/rand/1/bin scheme: mutant `V = X[r1] + F·(X[r2] − X[r3])` with `F = 0.5`,
binomial crossover `CR = 0.9`. Selection combines parents + offspring,
applies non-dominated sort + crowding distance, and truncates to N. Robust on
the continuous thickness vars; less effective on the integer material vars.

References: R. Storn and K. Price (DE), 1997; multiple multi-objective DE
variants in the 2010-2020 literature.

## 6. MOGWO — Mirjalili et al. 2016

Multi-objective Grey Wolf Optimizer. Three leaders α, β, δ are sampled from
the archive each iteration; each follower wolf computes three guess
positions (one per leader) and averages them. Coefficient `a` decays linearly
2 → 0; `A = 2 a r1 − a`, `C = 2 r2`. Few hyperparameters; appears widely in
2023+ envelope-LCA papers.

Reference: S. Mirjalili et al., "Multi-objective grey wolf optimizer: A novel
algorithm for multi-criterion optimization," *Expert Systems with
Applications*, 47:106-119, 2016.

## 7. MOWOA — Multi-objective Whale Optimization Algorithm

Two-phase per whale per iteration: (a) shrinking encircling / random search
when `coin < 0.5` — the leader is approached when |A| < 1, otherwise a
random whale; (b) spiral attack when `coin ≥ 0.5` — `X' = D' · exp(b·l) ·
cos(2π l) + L`. Strong exploitation phase. Pan et al. 2024 used a variant of
this on RC-frame embodied carbon.

Reference: S. Mirjalili and A. Lewis, "The Whale Optimization Algorithm,"
*Adv. Eng. Softw.*, 95:51-67, 2016.

## 8. MOACO — Multi-objective Ant Colony Optimization

Pheromone matrix `tau[element][material_idx]` biases material selection by
each ant via roulette over `tau^α · eta^β`. The heuristic `eta` is a
low-carbon-per-mass preference (`1 / (1 + ec_a1_a3 · density / 1000)`).
Thicknesses are uniformly sampled (continuous). After each colony pass, all
pheromone evaporates by `rho = 0.1`, then rank-0 ants deposit pheromone
proportional to their carbon advantage.

Reference: M. Dorigo et al., 1996 (ACO); multi-objective extensions in
the LCA-retrofit literature 2022-2024.

## 9. MOABC — Multi-objective Artificial Bee Colony

Three bee phases per iteration:
- **Employed bees** (N): each food source perturbs one variable using a
  partner; replace if dominates (or 0.5 prob if non-dominated).
- **Onlooker bees** (N): rank-fitness-weighted roulette picks a source; same
  perturbation logic.
- **Scout phase**: any source whose `trials` counter exceeds the limit
  (`max(5, 2 · dim)`) is reset to a random feasible point.

Reference: D. Karaboga, 2005 (ABC); MOABC adapted for engineering trade-offs.

## 10. MOAOA — Multi-objective Archimedes Optimization Algorithm

Hashim 2021. Each "object" has position, density (den), volume (vol), and
acceleration (acc). Transfer factor `TF = exp((iter − max)/max)` gates
exploration/exploitation:

- `TF ≤ 0.5` (collisions / exploration): position updated toward a random
  object using normalized acceleration.
- `TF > 0.5` (no collisions / exploitation): position updated toward the
  best object with sign-flip factor F.

Hyperparams `C1 = 2, C2 = 6, C3 = 2`. Strong on constrained mixed problems
per recent green-building studies.

Reference: F. A. Hashim et al., "Archimedes optimization algorithm: a new
metaheuristic algorithm for solving optimization problems," *Applied
Intelligence*, 51(3):1531-1551, 2021.

## 11. Hybrid: NSGA-II + Local Search (memetic)

Subclass of NSGA-II that overrides `endOfGeneration()`. After each generation
the rank-0 (Pareto-optimal) solutions get a small Gaussian perturbation on
the **thickness** variables only (material indices are discrete and a re-roll
is no better than NSGA-II's regular operators). Step size `σ = 5% × range`,
shrinking with iteration. If the perturbed candidate dominates the original,
it replaces it. 2 LS attempts per rank-0 solution per generation.

## 12. Hybrid: MOPSO + Lévy flight mutation

Subclass of MOPSO that overrides `endOfIteration()`. With probability 0.5 per
iteration, one random particle's position is replaced by a Lévy-flight step
around the current archive leader: `x_new = leader + 0.05 · range · L_β(1.5)`.
Lévy's heavy-tailed jumps escape local optima common in the discrete
material-choice space.

Reference: I. Pavlyukevich, "Lévy flights, non-local search and simulated
annealing," *J. Comput. Phys.*, 226(2):1830-1844, 2007.

---

## Cross-cutting design notes

- **Mixed-int handling**: all decision variables are stored as floats. The
  material-index portion is rounded at evaluation time (`Problem::decodeAssignments`).
  This lets every algorithm use SBX, polynomial mutation, DE recombination,
  or PSO velocity updates without special-casing integers.
- **Reproducibility**: each algorithm seeds its PRNG with `job.seed + algo_idx`
  in the runner, so a given (job, seed) reproduces all 12 results exactly.
- **Status callbacks**: `BaseEvolutionary::maybeTick()` invokes the runner's
  callback at iter 1, every `tick_every` iters, and at the final iter — used
  by `ChunkedRunner` to update `status.json` for live UI progress.
- **Hypervolume**: 2D ‐ computed against a reference point of `1.10 × max
  obj` in the final archive. Comparable across runs of the *same* problem;
  not directly comparable across different decision-variable structures.

---

## Picked over Firefly / Harmony Search

The plan originally listed Firefly and Harmony Search. Both got dropped in
favour of MOACO and MOAOA, which have stronger published efficacy on
mixed-discrete LCA optimization in 2022-2024 literature (MOACO maps
naturally to discrete material-per-element; MOAOA's mixed exploration/
exploitation gates handle constrained mixed problems well).

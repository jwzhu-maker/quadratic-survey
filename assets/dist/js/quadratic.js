/**
 * This file contains the functions to dynamically calculate the credits and votes for each option
 *
 */

function extract_values(num, creditsFromId) {
    const more_credits = $('#more_credits_' + num);
    let more_credits_value = parseInt(more_credits.text());
    // console.log(more_credits_value);
    const more_votes = $('#more_votes_' + num);
    let more_votes_value = parseInt(more_votes.val());
    // console.log(more_votes_value);
    const less_credits = $('#less_credits_' + num);
    let less_credits_value = parseInt(less_credits.text());
    // console.log(less_credits_value);
    const less_votes = $('#less_votes_' + num);
    let less_votes_value = parseInt(less_votes.val());
    // console.log(less_votes_value);
    const total_credits_element = $('#total_credits_' + creditsFromId);
    const total_credits = parseInt(total_credits_element.val());
    // console.log(total_credits);
    const remaining_credits_element = $('#remaining_credits_' + creditsFromId);
    let remaining_credits = parseInt(remaining_credits_element.val());
    // console.log(remaining_credits);
    return {
        more_credits,
        more_credits_value,
        more_votes,
        more_votes_value,
        less_credits,
        less_credits_value,
        less_votes,
        less_votes_value,
        remaining_credits_element,
        remaining_credits
    };
}

function set_back_values(more_credits, more_credits_value, more_votes, more_votes_value, less_credits, less_credits_value, less_votes, less_votes_value, remaining_credits_element, remaining_credits) {
    more_credits.html(more_credits_value);
    more_votes.val(more_votes_value);
    less_credits.html(less_credits_value);
    less_votes.val(less_votes_value);
    remaining_credits_element.val(remaining_credits);
}

/**
 * This will show the credits and votes for each option
 * @param _this
 * @param num
 * @param creditsFromId
 */
function more_credits(_this, num, creditsFromId) {
    let {
        more_credits,
        more_credits_value,
        more_votes,
        more_votes_value,
        less_credits,
        less_credits_value,
        less_votes,
        less_votes_value,
        remaining_credits_element,
        remaining_credits
    } = extract_values(num, creditsFromId);

    if (less_votes_value > 0) {
        less_votes_value--;
        less_credits_value = sqr(less_votes_value);
        remaining_credits += (2 * less_votes_value + 1);
    } else {
        more_votes_value++;
        more_credits_value = sqr(more_votes_value);
        if (remaining_credits >= (2 * more_votes_value - 1)) {
            remaining_credits -= (2 * more_votes_value - 1);
        } else {
            more_votes_value--;
            more_credits_value = sqr(more_votes_value);
            // remaining_credits += 2 * more_credits_value + 1;
            alert('Insufficient Credits');
        }
    }
    set_back_values(more_credits, more_credits_value, more_votes, more_votes_value, less_credits, less_credits_value, less_votes, less_votes_value, remaining_credits_element, remaining_credits);
}

function less_credits(_this, num, creditsFromId) {
    let {
        more_credits,
        more_credits_value,
        more_votes,
        more_votes_value,
        less_credits,
        less_credits_value,
        less_votes,
        less_votes_value,
        remaining_credits_element,
        remaining_credits
    } = extract_values(num, creditsFromId);

    if (more_votes_value > 0) {
        more_votes_value--;
        more_credits_value = sqr(more_votes_value);
        remaining_credits += (2 * more_votes_value + 1);
    } else {
        less_votes_value++;
        less_credits_value = sqr(less_votes_value);
        if (remaining_credits >= (2 * less_votes_value - 1)) {
            remaining_credits -= (2 * less_votes_value - 1);
        } else {
            less_votes_value--;
            less_credits_value = sqr(less_votes_value);
            alert('Insufficient Credits');
        }
    }

    set_back_values(more_credits, more_credits_value, more_votes, more_votes_value, less_credits, less_credits_value, less_votes, less_votes_value, remaining_credits_element, remaining_credits);

}

function sqr(x) {
    return x * x;
}